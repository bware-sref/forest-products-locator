<?php

use App\Enums\UserRoles;
use App\Mail\StalledQueueAlert;
use App\Models\QueueJob;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    $this->freezeSecond();
    config(['alerts.stalled_queue' => ['threshold_minutes' => 10, 'cooldown_minutes' => 60]]);
});

function queuedJob(int $readyMinutesAgo, ?int $reservedMinutesAgo = null): QueueJob
{
    return QueueJob::create([
        'queue' => 'default',
        'payload' => json_encode(['displayName' => 'App\Jobs\GeocodeMill']),
        'attempts' => 0,
        'reserved_at' => $reservedMinutesAgo === null ? null : now()->subMinutes($reservedMinutesAgo)->getTimestamp(),
        'available_at' => now()->subMinutes($readyMinutesAgo)->getTimestamp(),
        'created_at' => now()->subMinutes($readyMinutesAgo)->getTimestamp(),
    ]);
}

/**
 * Two scheduler runs, a minute apart: the fewest that can raise the alert.
 */
function checkQueueTwice(): void
{
    test()->artisan('jobs:stalled-alert')->assertSuccessful();
    test()->travel(1)->minutes();
    test()->artisan('jobs:stalled-alert')->assertSuccessful();
}

test('it emails only Superadmins when a job has waited too long and nothing is running', function () {
    Mail::fake();
    $super = filamentUser(role: UserRoles::SUPER);
    filamentUser(role: UserRoles::ADMIN);
    queuedJob(readyMinutesAgo: 11);

    checkQueueTwice();

    Mail::assertSent(StalledQueueAlert::class, function (StalledQueueAlert $mail) use ($super) {
        $mail->assertSeeInHtml('1 job waiting')->assertSeeInHtml('GeocodeMill');

        return collect($mail->to)->pluck('address')->all() === [$super->email];
    });
});

test('it writes the panel notice without using the queue that is stuck', function () {
    Mail::fake();
    config(['queue.default' => 'database']);
    $super = filamentUser(role: UserRoles::SUPER);
    queuedJob(readyMinutesAgo: 11);

    checkQueueTwice();

    expect($super->notifications()->sole()->data['title'])->toBe('The job queue is stalled')
        ->and(QueueJob::count())->toBe(1);
});

test('it stays quiet while the queue is healthy', function (array $jobs) {
    Mail::fake();
    filamentUser(role: UserRoles::SUPER);
    foreach ($jobs as $job) {
        queuedJob(...$job);
    }

    checkQueueTwice();

    Mail::assertNothingOutgoing();
})->with([
    'empty queue' => [[]],
    'recently queued' => [[[5]]],
    'delayed until later' => [[[-30]]],
    'backlog behind a running job' => [[[20], [20, 2]]],
]);

test('it alerts when the worker died partway through a job', function () {
    Mail::fake();
    filamentUser(role: UserRoles::SUPER);
    queuedJob(readyMinutesAgo: 30, reservedMinutesAgo: 20);

    checkQueueTwice();

    Mail::assertSent(StalledQueueAlert::class, 1);
});

test('it does not alert when the front of the queue has moved on since the last run', function () {
    Mail::fake();
    filamentUser(role: UserRoles::SUPER);
    $first = queuedJob(readyMinutesAgo: 30);
    queuedJob(readyMinutesAgo: 30);
    $this->artisan('jobs:stalled-alert');

    $first->delete();
    $this->artisan('jobs:stalled-alert');

    Mail::assertNothingOutgoing();
});

test('it reminds only after the cooldown', function () {
    Mail::fake();
    filamentUser(role: UserRoles::SUPER);
    queuedJob(readyMinutesAgo: 11);
    checkQueueTwice();

    $this->travel(59)->minutes();
    $this->artisan('jobs:stalled-alert');
    Mail::assertSent(StalledQueueAlert::class, 1);

    $this->travel(1)->minutes();
    $this->artisan('jobs:stalled-alert');
    Mail::assertSent(StalledQueueAlert::class, 2);
});

test('a new stall after a recovery alerts without waiting for the cooldown', function () {
    Mail::fake();
    $super = filamentUser(role: UserRoles::SUPER);
    $job = queuedJob(readyMinutesAgo: 11);
    checkQueueTwice();

    $job->delete();
    $this->artisan('jobs:stalled-alert');
    queuedJob(readyMinutesAgo: 11);
    checkQueueTwice();

    Mail::assertSent(StalledQueueAlert::class, 2);
    expect($super->notifications()->count())->toBe(2);
});

test('a threshold of 0 turns it off', function () {
    Mail::fake();
    filamentUser(role: UserRoles::SUPER);
    config(['alerts.stalled_queue.threshold_minutes' => 0]);
    queuedJob(readyMinutesAgo: 60);

    checkQueueTwice();

    Mail::assertNothingOutgoing();
});

test('it is scheduled every minute', function () {
    $event = collect(app(Schedule::class)->events())
        ->first(fn ($event) => str_contains((string) $event->command, 'jobs:stalled-alert'));

    expect($event?->expression)->toBe('* * * * *');
});
