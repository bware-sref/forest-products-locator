<?php

namespace App\Console\Commands;

use App\Mail\DeploymentOwnershipFixed;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

/**
 * Run by deploy/bin/deploy-from-github.sh after a successful deployment found, and fixed, files in the site directory
 * that the site user didn't own. That means a command in the script isn't run as the site user, so someone should fix
 * the script. It runs from the new release, which is live by then, and sends directly rather than through the queue.
 */
#[Signature('deploy:notify-ownership
    {--release= : Name of the release that was deployed}
    {--branch= : Branch that was deployed}
    {--commit= : Commit that was deployed}
    {--owner= : The user:group the files were changed to}
    {--file-list= : File listing the paths whose owner was fixed, one per line}')]
#[Description('Email the people listed in DEPLOY_FAILURE_NOTIFY_EMAILS that a deployment had to fix file ownership')]
class NotifyDeploymentOwnership extends Command
{
    private const MAX_PATHS = 100;

    public function handle(): int
    {
        $recipients = config('deploy.failure_notify_emails');

        if ($recipients === []) {
            $this->error('DEPLOY_FAILURE_NOTIFY_EMAILS is empty, so there is no one to notify.');

            return self::FAILURE;
        }

        $paths = $this->paths($this->option('file-list'));

        Mail::to($recipients)->send(new DeploymentOwnershipFixed(
            release: $this->option('release') ?: 'unknown',
            branch: $this->option('branch') ?: 'unknown',
            commit: $this->option('commit') ?: 'unknown',
            owner: $this->option('owner') ?: 'unknown',
            paths: array_slice($paths, 0, self::MAX_PATHS),
            pathCount: count($paths),
            host: gethostname() ?: 'unknown',
        ));

        $this->info('Sent the file ownership notice.');

        return self::SUCCESS;
    }

    /**
     * @return list<string>
     */
    private function paths(?string $listFile): array
    {
        if (! $listFile || ! is_readable($listFile)) {
            return [];
        }

        return array_values(array_filter(
            preg_split('/\R/', (string) file_get_contents($listFile)),
            fn (string $path): bool => $path !== '',
        ));
    }
}
