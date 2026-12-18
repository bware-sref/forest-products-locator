<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\NotifiesSuperadminsInPanel;
use App\Jobs\Concerns\ResolvesReviewRecipients;
use App\Mail\UrgentJobFailureAlert;
use App\Models\AlertMarker;
use App\Models\FailedJob;
use App\Support\FailedJobSummary;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;

#[Signature('jobs:failure-alert')]
#[Description('Alert Superadmins straight away when many jobs fail in a short time')]
class SendUrgentJobFailureAlert extends Command
{
    use NotifiesSuperadminsInPanel, ResolvesReviewRecipients;

    public function handle(): int
    {
        ['threshold' => $threshold, 'window_minutes' => $window, 'cooldown_minutes' => $cooldown] = config('alerts.urgent_job_failures');

        if ($threshold < 1) {
            return self::SUCCESS;
        }

        $marker = AlertMarker::firstOrNew(['name' => 'urgent-job-failures']);

        if ($marker->last_sent_at?->gt(now()->subMinutes($cooldown))) {
            return self::SUCCESS;
        }

        // reaches back past the window so a burst that straddles two runs, or a late run, is still seen whole
        $recent = FailedJob::query()
            ->select(['id', 'failed_at'])
            ->where('id', '>', $marker->last_failed_job_id)
            ->where('failed_at', '>=', now()->subMinutes($window + 2))
            ->orderBy('failed_at')
            ->get();

        $peak = $this->mostWithin($recent, $window * 60);

        if ($peak <= $threshold) {
            return self::SUCCESS;
        }

        $recipients = $this->getSuperadmins();

        if ($recipients === []) {
            $this->error('There is no Superadmin to send the alert to.');

            return self::FAILURE;
        }

        $this->notifyInPanel(
            $marker,
            $cooldown,
            title: "{$peak} jobs failed within {$window} ".str('minute')->plural($window),
            body: 'The errors and stack traces are on the Failed Jobs page.',
            linkLabel: 'View failed jobs',
            url: route('filament.admin.resources.queue.failed.index', absolute: false),
        );

        $failedJobs = FailedJob::query()
            ->select(['id', 'payload', 'exception', 'failed_at'])
            ->whereKey($recent->modelKeys())
            ->lazyById(200);

        Mail::to($recipients)->send(new UrgentJobFailureAlert($peak, $window, FailedJobSummary::group($failedJobs)));

        $marker->fill(['last_failed_job_id' => $recent->max('id'), 'last_sent_at' => now()])->save();
        $this->info('Sent the urgent failed job alert.');

        return self::SUCCESS;
    }

    /**
     * The largest number of failures that fall within any span of $seconds.
     *
     * @param  Collection<int, FailedJob>  $failedJobs  oldest first
     */
    private function mostWithin(Collection $failedJobs, int $seconds): int
    {
        $times = $failedJobs->map(fn (FailedJob $failedJob) => $failedJob->failed_at->getTimestamp())->values()->all();
        $most = 0;
        $start = 0;

        foreach ($times as $end => $time) {
            while ($time - $times[$start] > $seconds) {
                $start++;
            }

            $most = max($most, $end - $start + 1);
        }

        return $most;
    }
}
