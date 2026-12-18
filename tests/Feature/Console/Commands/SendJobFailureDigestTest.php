<?php

use App\Enums\UserRoles;
use App\Mail\JobFailureDigest;
use App\Models\AlertMarker;
use App\Models\FailedJob;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

function recordFailure(string $error = 'RuntimeException: Boom', string $job = 'App\Jobs\GeocodeMill'): FailedJob
{
    return FailedJob::create([
        'uuid' => (string) Str::uuid(),
        'connection' => 'database',
        'queue' => 'default',
        'payload' => json_encode(['displayName' => $job]),
        'exception' => $error."\n#0 stack trace",
        'failed_at' => now(),
    ]);
}

/**
 * The digest sent by the last run of the command.
 */
function sentDigest(): JobFailureDigest
{
    return Mail::sent(JobFailureDigest::class)->last();
}

test('it emails Superadmins and Administrators, but not State Agents', function () {
    Mail::fake();
    $super = filamentUser(role: UserRoles::SUPER);
    $admin = filamentUser(role: UserRoles::ADMIN);
    filamentUser(role: UserRoles::AGENT);
    recordFailure();

    $this->artisan('jobs:failure-digest')->assertSuccessful();

    Mail::assertSent(JobFailureDigest::class, 1);
    expect(collect(sentDigest()->to)->pluck('address')->sort()->values()->all())
        ->toBe(collect([$super->email, $admin->email])->sort()->values()->all());
});

test('it sends nothing when no job has failed', function () {
    Mail::fake();
    filamentUser(role: UserRoles::SUPER);

    $this->artisan('jobs:failure-digest')->assertSuccessful();

    Mail::assertNothingOutgoing();
});

test('it reports each failure only once', function () {
    Mail::fake();
    filamentUser(role: UserRoles::SUPER);

    recordFailure('RuntimeException: Old');
    $this->artisan('jobs:failure-digest');
    $this->artisan('jobs:failure-digest');

    Mail::assertSent(JobFailureDigest::class, 1);

    recordFailure('RuntimeException: New');
    $this->artisan('jobs:failure-digest');

    expect(array_column(sentDigest()->groups, 'error'))->toBe(['RuntimeException: New']);
});

test('it groups failures that differ only in ids, quoted values and file location, most frequent first', function () {
    Mail::fake();
    filamentUser(role: UserRoles::SUPER);
    recordFailure('RuntimeException: Other problem');
    recordFailure("RuntimeException: Mill 12 has no 'Athens' in /var/www/a/File.php:10");
    recordFailure("RuntimeException: Mill 345 has no 'Macon' in /var/www/b/File.php:12");
    recordFailure("RuntimeException: Mill 12 has no 'Athens'", 'App\Jobs\ProcessMillState');

    $this->artisan('jobs:failure-digest');

    $groups = sentDigest()->groups;
    expect($groups)->toHaveCount(3)
        ->and($groups[0])->toMatchArray([
            'job' => 'App\Jobs\GeocodeMill',
            'error' => "RuntimeException: Mill 12 has no 'Athens'",
            'count' => 2,
        ]);
    expect(sentDigest())
        ->assertHasSubject('Testing:: 4 failed jobs on '.config('app.name'))
        ->assertSeeInHtml('2 &times; GeocodeMill', false);
});

test('it lists a limited number of groups and counts the rest', function () {
    Mail::fake();
    filamentUser(role: UserRoles::SUPER);
    foreach (range(1, JobFailureDigest::MAX_GROUPS + 2) as $number) {
        recordFailure('RuntimeException: Boom', "App\\Jobs\\Job{$number}");
    }

    $this->artisan('jobs:failure-digest');

    sentDigest()->assertSeeInHtml('Not shown: 2 more kinds of failure, 2 jobs in all.');
});

test('it does not turn markup in an error message into a link', function () {
    Mail::fake();
    filamentUser(role: UserRoles::SUPER);
    recordFailure('RuntimeException: [click](https://evil.example) <a href="https://evil.example">here</a>');

    $this->artisan('jobs:failure-digest');

    sentDigest()->assertDontSeeInHtml('href="https://evil.example"', false);
});

test('a failed send leaves the failures to be reported next time', function () {
    filamentUser(role: UserRoles::SUPER);
    recordFailure();
    Mail::shouldReceive('to->send')->andThrow(new RuntimeException('Mail server is down'));

    expect(fn () => $this->artisan('jobs:failure-digest')->run())->toThrow('Mail server is down');

    expect(AlertMarker::count())->toBe(0);
});

test('it is scheduled hourly', function () {
    $event = collect(app(Schedule::class)->events())
        ->first(fn ($event) => str_contains((string) $event->command, 'jobs:failure-digest'));

    expect($event?->expression)->toBe('0 * * * *');
});
