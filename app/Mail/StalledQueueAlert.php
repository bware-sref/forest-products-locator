<?php

namespace App\Mail;

use App\Jobs\Concerns\SendsMailFromMultipleEnvironments;
use App\Models\QueueJob;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Carbon;

/**
 * Like JobFailureDigest: not queued (the queue is what's stuck), and plain HTML.
 */
class StalledQueueAlert extends Mailable
{
    use SendsMailFromMultipleEnvironments;

    public function __construct(
        public int $waiting,
        public QueueJob $oldest,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: $this->applyEnvironmentPrefix('URGENT: the job queue is stalled on '.config('app.name')),
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.stalled_queue_alert',
            with: [
                'jobName' => class_basename($this->oldest->job_name),
                'since' => Carbon::createFromTimestamp($this->oldest->available_at, config('app.timezone')),
                'url' => route('filament.admin.resources.queue.pending.index'),
            ],
        );
    }
}
