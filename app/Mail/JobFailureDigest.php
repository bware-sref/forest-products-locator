<?php

namespace App\Mail;

use App\Jobs\Concerns\SendsMailFromMultipleEnvironments;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Carbon;

/**
 * Deliberately not queued: it has to arrive when the queue is what's broken. The view is plain HTML rather than
 * markdown, because error messages can contain submitted data, which markdown could turn into links.
 */
class JobFailureDigest extends Mailable
{
    use SendsMailFromMultipleEnvironments;

    public const MAX_GROUPS = 20;

    /**
     * @param  list<array{job: string, error: string, count: int, first: Carbon, last: Carbon}>  $groups
     */
    public function __construct(
        public array $groups,
    ) {}

    public function envelope(): Envelope
    {
        $total = $this->total();

        return new Envelope(
            subject: $this->applyEnvironmentPrefix("{$total} failed ".str('job')->plural($total).' on '.config('app.name')),
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.job_failure_digest',
            with: [
                'total' => $this->total(),
                'shown' => array_slice($this->groups, 0, self::MAX_GROUPS),
                'omitted' => array_slice($this->groups, self::MAX_GROUPS),
                'url' => route('filament.admin.resources.queue.failed.index'),
            ],
        );
    }

    private function total(): int
    {
        return array_sum(array_column($this->groups, 'count'));
    }
}
