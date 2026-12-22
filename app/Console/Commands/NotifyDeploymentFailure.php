<?php

namespace App\Console\Commands;

use App\Mail\DeploymentFailed;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

/**
 * Run by deploy/bin/deploy-from-github.sh, which has no mail tools of its own, after a failed deployment has been
 * rolled back. It runs from the previous release, so it sends directly rather than through the queue.
 */
#[Signature('deploy:notify-failure
    {--release= : Name of the release that failed}
    {--branch= : Branch being deployed}
    {--commit= : Commit being deployed}
    {--log-file= : File holding the deployment output}
    {--site-down : The rollback failed and the site was left in maintenance mode}')]
#[Description('Email the people listed in DEPLOY_FAILURE_NOTIFY_EMAILS that a deployment failed')]
class NotifyDeploymentFailure extends Command
{
    private const LOG_LINES = 80;

    public function handle(): int
    {
        $recipients = config('deploy.failure_notify_emails');

        if ($recipients === []) {
            $this->error('DEPLOY_FAILURE_NOTIFY_EMAILS is empty, so there is no one to notify.');

            return self::FAILURE;
        }

        Mail::to($recipients)->send(new DeploymentFailed(
            release: $this->option('release') ?: 'unknown',
            branch: $this->option('branch') ?: 'unknown',
            commit: $this->option('commit') ?: 'unknown',
            siteDown: (bool) $this->option('site-down'),
            logTail: $this->logTail($this->option('log-file')),
            host: gethostname() ?: 'unknown',
        ));

        $this->info('Sent the deployment failure notice.');

        return self::SUCCESS;
    }

    /**
     * The last lines of the deployment output, without terminal colour codes.
     */
    private function logTail(?string $path): string
    {
        if (! $path || ! is_readable($path)) {
            return '';
        }

        $lines = preg_split('/\R/', rtrim((string) file_get_contents($path)));
        $tail = implode("\n", array_slice($lines, -self::LOG_LINES));

        return preg_replace('/\e\[[0-9;?]*[A-Za-z]/', '', $tail);
    }
}
