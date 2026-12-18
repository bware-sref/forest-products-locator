<?php

namespace App\Console\Commands;

use App\Jobs\Concerns\ResolvesReviewRecipients;
use App\Mail\JobFailureDigest;
use App\Models\AlertMarker;
use App\Models\FailedJob;
use App\Support\FailedJobSummary;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

#[Signature('jobs:failure-digest')]
#[Description('Email Superadmins and Administrators the jobs that have failed since the last digest')]
class SendJobFailureDigest extends Command
{
    use ResolvesReviewRecipients;

    public function handle(): int
    {
        $marker = AlertMarker::firstOrNew(['name' => 'job-failure-digest']);

        // fixed up front, so a job failing while we work is left for the next digest rather than skipped
        $newestId = (int) FailedJob::max('id');

        $failedJobs = FailedJob::query()
            ->select(['id', 'payload', 'exception', 'failed_at'])
            ->where('id', '>', $marker->last_failed_job_id)
            ->where('id', '<=', $newestId);

        if (! $failedJobs->exists()) {
            $this->info('No new failed jobs.');

            return self::SUCCESS;
        }

        $recipients = $this->getSiteReviewers();

        if ($recipients === []) {
            $this->error('There is no Superadmin or Administrator to send the digest to.');

            return self::FAILURE;
        }

        // sent now, not queued; if sending throws, the marker stays put and the next run tries again
        Mail::to($recipients)->send(new JobFailureDigest(FailedJobSummary::group($failedJobs->lazyById(200))));

        $marker->fill(['last_failed_job_id' => $newestId])->save();
        $this->info('Sent the failed job digest.');

        return self::SUCCESS;
    }
}
