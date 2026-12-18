<?php

namespace App\Mail;

use App\Jobs\Concerns\SendsMailFromMultipleEnvironments;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Carbon;

/**
 * Like JobFailureDigest: not queued, and plain HTML.
 */
class UrgentJobFailureAlert extends Mailable
{
    use SendsMailFromMultipleEnvironments;

    /**
     * @param  int  $peak  the most failures seen within one window
     * @param  list<array{job: string, error: string, count: int, first: Carbon, last: Carbon}>  $groups
     */
    public function __construct(
        public int $peak,
        public int $windowMinutes,
        public array $groups,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: $this->applyEnvironmentPrefix("URGENT: {$this->peak} jobs failed within {$this->window()} on ".config('app.name')),
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.urgent_job_failure_alert',
            with: [
                'window' => $this->window(),
                'total' => array_sum(array_column($this->groups, 'count')),
                'shown' => array_slice($this->groups, 0, JobFailureDigest::MAX_GROUPS),
                'omitted' => array_slice($this->groups, JobFailureDigest::MAX_GROUPS),
                'url' => route('filament.admin.resources.queue.failed.index'),
            ],
        );
    }

    private function window(): string
    {
        return $this->windowMinutes === 1 ? '1 minute' : "{$this->windowMinutes} minutes";
    }
}
