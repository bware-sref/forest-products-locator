<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A row of the `jobs` table: queued work waiting to run, or being run right now (reserved_at is set).
 *
 * @property int $id
 * @property string $queue
 * @property string $payload
 * @property int $attempts
 * @property int|null $reserved_at
 * @property int $available_at
 * @property int $created_at
 * @property-read string $job_name
 */
class QueueJob extends Model
{
    protected $table = 'jobs';

    public $timestamps = false;

    protected $guarded = [];

    /**
     * "App\Jobs\GeocodeMill", from the payload; mail and notifications are queued as wrapper jobs, so those show their wrapper.
     */
    protected function jobName(): Attribute
    {
        return Attribute::get(fn (): string => json_decode($this->payload, true)['displayName'] ?? 'Unknown');
    }

    public function status(): string
    {
        return match (true) {
            $this->reserved_at !== null => 'Running',
            $this->available_at > time() => 'Waiting to retry',
            default => 'Queued',
        };
    }

    public function createdAtTime(): Carbon
    {
        return Carbon::createFromTimestamp($this->created_at);
    }
}
