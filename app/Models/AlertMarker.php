<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * What one kind of queue alert has already reported (`failed_jobs`) or seen (`jobs`).
 */
class AlertMarker extends Model
{
    protected $fillable = ['name', 'last_failed_job_id', 'last_sent_at', 'panel_notified_at', 'watched_job_id'];

    protected $attributes = ['last_failed_job_id' => 0];

    protected function casts(): array
    {
        return ['last_failed_job_id' => 'integer', 'last_sent_at' => 'datetime', 'panel_notified_at' => 'datetime', 'watched_job_id' => 'integer'];
    }
}
