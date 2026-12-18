<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/**
 * Daily statistics history (App\Statistics\Snapshots). Runs late in the day so it reflects that day's changes.
 * Needs the scheduler running on the server (a systemd timer runs `php artisan schedule:run` every minute); without it, the Statistics
 * pages still record a snapshot the first time someone opens them each day.
 */
Schedule::command('statistics:snapshot')->dailyAt('23:30');

/**
 * Failed jobs, at most one email an hour and none when nothing failed.
 */
Schedule::command('jobs:failure-digest')->hourly()->withoutOverlapping(10);

/**
 * Immediate alert to Superadmins when many jobs fail at once; thresholds in config/alerts.php.
 */
Schedule::command('jobs:failure-alert')->everyMinute()->withoutOverlapping(10);

/**
 * Alert to Superadmins when queued jobs are waiting and no worker is taking them.
 */
Schedule::command('jobs:stalled-alert')->everyMinute()->withoutOverlapping(10);
