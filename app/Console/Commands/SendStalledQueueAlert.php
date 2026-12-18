<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\NotifiesSuperadminsInPanel;
use App\Jobs\Concerns\ResolvesReviewRecipients;
use App\Mail\StalledQueueAlert;
use App\Models\AlertMarker;
use App\Models\QueueJob;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Mail;

#[Signature('jobs:stalled-alert')]
#[Description('Alert Superadmins when queued jobs are waiting and nothing is processing them')]
class SendStalledQueueAlert extends Command
{
    use NotifiesSuperadminsInPanel, ResolvesReviewRecipients;

    public function handle(): int
    {
        ['threshold_minutes' => $threshold, 'cooldown_minutes' => $cooldown] = config('alerts.stalled_queue');

        if ($threshold < 1) {
            return self::SUCCESS;
        }

        $marker = AlertMarker::firstOrNew(['name' => 'stalled-queue']);
        $cutoff = now()->subMinutes($threshold)->getTimestamp();

        // includes a job reserved long ago: the worker died while running it
        $waiting = QueueJob::query()->where(fn (Builder $query) => $query
            ->where(fn (Builder $query) => $query->whereNull('reserved_at')->where('available_at', '<=', $cutoff))
            ->orWhere('reserved_at', '<=', $cutoff));

        $oldest = (clone $waiting)->orderBy('id')->first();

        if (! $oldest) {
            // recovered, so the next stall alerts straight away
            if ($marker->exists) {
                $marker->fill(['watched_job_id' => null, 'last_sent_at' => null, 'panel_notified_at' => null])->save();
            }

            return self::SUCCESS;
        }

        // A busy worker can be caught between two jobs, so the same job also has to be at the front on two runs running.
        $sameAsLastRun = $marker->watched_job_id === $oldest->id;
        $marker->fill(['watched_job_id' => $oldest->id])->save();

        if (
            ! $sameAsLastRun
            || QueueJob::where('reserved_at', '>', $cutoff)->exists()
            || $marker->last_sent_at?->gt(now()->subMinutes($cooldown))
        ) {
            return self::SUCCESS;
        }

        $recipients = $this->getSuperadmins();

        if ($recipients === []) {
            $this->error('There is no Superadmin to send the alert to.');

            return self::FAILURE;
        }

        $count = $waiting->count();

        $this->notifyInPanel(
            $marker,
            $cooldown,
            title: 'The job queue is stalled',
            body: "{$count} ".str('job')->plural($count).' waiting and nothing is being processed.',
            linkLabel: 'View pending jobs',
            url: route('filament.admin.resources.queue.pending.index', absolute: false),
        );

        Mail::to($recipients)->send(new StalledQueueAlert($count, $oldest));

        $marker->fill(['last_sent_at' => now()])->save();
        $this->info('Sent the stalled queue alert.');

        return self::SUCCESS;
    }
}
