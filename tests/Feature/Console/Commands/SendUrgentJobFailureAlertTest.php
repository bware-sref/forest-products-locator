<?php

use App\Enums\UserRoles;
use App\Mail\UrgentJobFailureAlert;
use App\Models\FailedJob;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->freezeSecond();
    config(['alerts.urgent_job_failures' => ['threshold' => 3, 'window_minutes' => 1, 'cooldown_minutes' => 30]]);
});

function failJobs(int $count, int $secondsAgo = 0): void
{
    foreach (range(1, $count) as $ignored) {
        FailedJob::create([
            'uuid' => (string) Str::uuid(),
            'connection' => 'database',
            'queue' => 'default',
            'payload' => json_encode(['displayName' => 'App\Jobs\GeocodeMill']),
            'exception' => "RuntimeException: Boom\n#0 stack trace",
            'failed_at' => now()->subSeconds($secondsAgo),
        ]);
    }
}

test('it emails only Superadmins when more than the threshold fail within the window', function () {
    Mail::fake();
    $super = filamentUser(role: UserRoles::SUPER);
    filamentUser(role: UserRoles::ADMIN);
    failJobs(4);

    $this->artisan('jobs:failure-alert')->assertSuccessful();

    Mail::assertSent(UrgentJobFailureAlert::class, function (UrgentJobFailureAlert $mail) use ($super) {
        $mail->assertHasSubject('Testing:: URGENT: 4 jobs failed within 1 minute on '.config('app.name'))
            ->assertSeeInHtml('4 &times; GeocodeMill', false);

        return collect($mail->to)->pluck('address')->all() === [$super->email];
    });
});

test('it puts one notice in the panel for each Superadmin, even while the email keeps failing', function () {
    $super = filamentUser(role: UserRoles::SUPER);
    $admin = filamentUser(role: UserRoles::ADMIN);
    Mail::shouldReceive('to')->andThrow(new RuntimeException('Mail is down'));
    failJobs(4);

    expect(fn () => $this->artisan('jobs:failure-alert')->run())->toThrow(RuntimeException::class);
    expect(fn () => $this->artisan('jobs:failure-alert')->run())->toThrow(RuntimeException::class);

    expect($super->notifications()->sole()->data)
        ->title->toBe('4 jobs failed within 1 minute')
        ->format->toBe('filament')
        ->and($admin->notifications()->count())->toBe(0);
});

test('it stays quiet at the threshold, or when the failures are spread out', function (array $batches) {
    Mail::fake();
    filamentUser(role: UserRoles::SUPER);
    foreach ($batches as $secondsAgo => $count) {
        failJobs($count, $secondsAgo);
    }

    $this->artisan('jobs:failure-alert')->assertSuccessful();

    Mail::assertNothingOutgoing();
})->with([
    'exactly the threshold' => [[0 => 3]],
    'further apart than the window' => [[0 => 2, 90 => 2]],
    'long past' => [[600 => 10]],
]);

test('it counts a burst that began before the previous minute', function () {
    Mail::fake();
    filamentUser(role: UserRoles::SUPER);
    failJobs(2, secondsAgo: 100);
    failJobs(2, secondsAgo: 50);

    $this->artisan('jobs:failure-alert');

    Mail::assertSent(UrgentJobFailureAlert::class, 1);
});

test('it waits out the cooldown before alerting again', function () {
    Mail::fake();
    filamentUser(role: UserRoles::SUPER);
    failJobs(4);
    $this->artisan('jobs:failure-alert');

    $this->travel(29)->minutes();
    failJobs(4);
    $this->artisan('jobs:failure-alert');

    Mail::assertSent(UrgentJobFailureAlert::class, 1);

    $this->travel(1)->minutes();
    $this->artisan('jobs:failure-alert');

    Mail::assertSent(UrgentJobFailureAlert::class, 2);
});

test('it does not alert twice about the same failures', function () {
    Mail::fake();
    filamentUser(role: UserRoles::SUPER);
    config(['alerts.urgent_job_failures.cooldown_minutes' => 0]);
    failJobs(4);

    $this->artisan('jobs:failure-alert');
    $this->artisan('jobs:failure-alert');

    Mail::assertSent(UrgentJobFailureAlert::class, 1);
});

test('a threshold of 0 turns it off', function () {
    Mail::fake();
    filamentUser(role: UserRoles::SUPER);
    config(['alerts.urgent_job_failures.threshold' => 0]);
    failJobs(4);

    $this->artisan('jobs:failure-alert')->assertSuccessful();

    Mail::assertNothingOutgoing();
});

test('it is scheduled every minute', function () {
    $event = collect(app(Schedule::class)->events())
        ->first(fn ($event) => str_contains((string) $event->command, 'jobs:failure-alert'));

    expect($event?->expression)->toBe('* * * * *');
});
