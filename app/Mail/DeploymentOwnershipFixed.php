<?php

namespace App\Mail;

use App\Jobs\Concerns\SendsMailFromMultipleEnvironments;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Not queued (sent by the deploy script, like DeploymentFailed), and plain HTML.
 */
class DeploymentOwnershipFixed extends Mailable
{
    use SendsMailFromMultipleEnvironments;

    /**
     * @param  list<string>  $paths  the first of the paths whose owner was fixed
     * @param  int  $pathCount  how many there were in all
     */
    public function __construct(
        public string $release,
        public string $branch,
        public string $commit,
        public string $owner,
        public array $paths,
        public int $pathCount,
        public string $host,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->applyEnvironmentPrefix('Deployment to '.config('app.name').' had to fix file ownership'));
    }

    public function content(): Content
    {
        return new Content(view: 'mail.deployment_ownership_fixed');
    }
}
