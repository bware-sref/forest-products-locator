<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * How far through `failed_jobs` one kind of alert has reported.
 */
class AlertMarker extends Model
{
    protected $fillable = ['name', 'last_failed_job_id', 'last_sent_at'];

    protected $attributes = ['last_failed_job_id' => 0];

    protected function casts(): array
    {
        return ['last_failed_job_id' => 'integer', 'last_sent_at' => 'datetime'];
    }
}
