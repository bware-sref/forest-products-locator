<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Urgent failed job alert
    |--------------------------------------------------------------------------
    |
    | Superadmins are emailed when more than `threshold` jobs fail within `window_minutes`, and then not again for
    | `cooldown_minutes`. A threshold of 0 turns the alert off. The hourly digest is separate and unaffected.
    |
    */

    'urgent_job_failures' => [
        'threshold' => (int) env('JOB_ALERT_URGENT_THRESHOLD', 20),
        'window_minutes' => (int) env('JOB_ALERT_URGENT_WINDOW_MINUTES', 1),
        'cooldown_minutes' => (int) env('JOB_ALERT_URGENT_COOLDOWN_MINUTES', 30),
    ],

    /*
    |--------------------------------------------------------------------------
    | Stalled queue alert
    |--------------------------------------------------------------------------
    |
    | A dead queue worker fails no jobs, so this watches for waiting ones. Superadmins are emailed when a job has been
    | ready for more than `threshold_minutes` and nothing is being processed, then reminded every `cooldown_minutes`
    | while that lasts. Keep the threshold longer than the longest job timeout. A threshold of 0 turns the alert off.
    |
    */

    'stalled_queue' => [
        'threshold_minutes' => (int) env('JOB_ALERT_STALLED_THRESHOLD_MINUTES', 10),
        'cooldown_minutes' => (int) env('JOB_ALERT_STALLED_COOLDOWN_MINUTES', 60),
    ],

];
