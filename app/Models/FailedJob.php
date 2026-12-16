<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * A row of the `failed_jobs` table: a job that ran out of attempts.
 *
 * @property int $id
 * @property string $uuid
 * @property string $connection
 * @property string $queue
 * @property string $payload
 * @property string $exception
 * @property Carbon $failed_at
 * @property-read string $job_name
 * @property-read string $error
 */
class FailedJob extends Model
{
    protected $table = 'failed_jobs';

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['failed_at' => 'datetime'];
    }

    protected function jobName(): Attribute
    {
        return Attribute::get(fn (): string => json_decode($this->payload, true)['displayName'] ?? 'Unknown');
    }

    /**
     * The first line of the exception ("RuntimeException: Geocoder timed out in /app/..."), without the stack trace.
     */
    protected function error(): Attribute
    {
        return Attribute::get(fn (): string => Str::before($this->exception, "\n"));
    }
}
