<?php

namespace App\Mail;

use App\Jobs\Concerns\SendsMailFromMultipleEnvironments;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Not queued (a failed deployment may have left the worker down), and plain HTML.
 */
class DeploymentFailed extends Mailable
{
    use SendsMailFromMultipleEnvironments;

    public function __construct(
        public string $release,
        public string $branch,
        public string $commit,
        public bool $siteDown,
        public string $logTail,
        public string $host,
    ) {}

    public function envelope(): Envelope
    {
        $subject = ($this->siteDown ? 'URGENT: ' : '').'Deployment to '.config('app.name').' failed'
            .($this->siteDown ? ' and the site is down' : '');

        return new Envelope(subject: $this->applyEnvironmentPrefix($subject));
    }

    public function content(): Content
    {
        return new Content(view: 'mail.deployment_failed');
    }
}
