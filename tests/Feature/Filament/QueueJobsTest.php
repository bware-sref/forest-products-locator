<?php

use App\Enums\UserRoles;
use App\Filament\Resources\FailedJobs\Pages\ListFailedJobs;
use App\Filament\Resources\QueueJobs\Pages\ListQueueJobs;
use App\Models\FailedJob;
use App\Models\QueueJob;
use Filament\Events\ServingFilament;
use Filament\Facades\Filament;
use Filament\Livewire\DatabaseNotifications;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;

/**
 * Queue pages: pending and failed jobs, queue.see to look, queue.edit to retry or delete.
 */
beforeEach(function () {
    Filament::setCurrentPanel('admin');
    ServingFilament::dispatch();
});

function pendingJob(array $attributes = []): QueueJob
{
    return QueueJob::create($attributes + [
        'queue' => 'default',
        'payload' => json_encode(['displayName' => 'App\Jobs\GeocodeMill']),
        'attempts' => 0,
        'available_at' => time(),
        'created_at' => time(),
    ]);
}

function failedJob(array $attributes = []): FailedJob
{
    return FailedJob::create($attributes + [
        'uuid' => (string) Str::uuid(),
        'connection' => 'database',
        'queue' => 'default',
        'payload' => json_encode(['displayName' => 'App\Jobs\SendContactEmail']),
        'exception' => "RuntimeException: Mail server said no in /app/x.php:12\nStack trace:\n#0 {main}",
    ]);
}

test('the queue pages need queue.see', function () {
    $this->actingAs(filamentUser(['mills.edit']));
    $this->get('/admin/queue/pending')->assertForbidden();
    $this->get('/admin/queue/failed')->assertForbidden();

    $this->actingAs(filamentUser(['queue.see']));
    $this->get('/admin/queue/pending')->assertOk();
    $this->get('/admin/queue/failed')->assertOk();
});

test('pending jobs show their name and status', function () {
    $queued = pendingJob();
    $running = pendingJob(['reserved_at' => time()]);
    $retrying = pendingJob(['available_at' => time() + 600, 'attempts' => 2]);

    $this->actingAs(filamentUser(['queue.see']));
    Livewire::test(ListQueueJobs::class)
        ->assertCanSeeTableRecords([$queued, $running, $retrying])
        ->assertTableColumnStateSet('status', 'Queued', $queued)
        ->assertTableColumnStateSet('status', 'Running', $running)
        ->assertTableColumnStateSet('status', 'Waiting to retry', $retrying)
        ->assertTableColumnStateSet('payload', 'App\Jobs\GeocodeMill', $queued);
});

test('a see-only user cannot delete pending jobs', function () {
    $job = pendingJob();

    $this->actingAs(filamentUser(['queue.see']));
    Livewire::test(ListQueueJobs::class)->assertTableActionHidden('delete', $job);

    $this->actingAs(filamentUser(['queue.edit']));
    Livewire::test(ListQueueJobs::class)->callTableAction('delete', $job);
    expect(QueueJob::count())->toBe(0);
});

test('failed jobs show the first line of the error', function () {
    $job = failedJob();

    $this->actingAs(filamentUser(['queue.see']));
    Livewire::test(ListFailedJobs::class)
        ->assertCanSeeTableRecords([$job])
        ->assertTableColumnStateSet('exception', 'RuntimeException: Mail server said no in /app/x.php:12', $job)
        ->assertTableActionHidden('retry', $job)
        ->assertTableActionHidden('delete', $job);
});

test('retrying a failed job puts it back on the queue', function () {
    $job = failedJob();

    $this->actingAs(filamentUser(['queue.edit']));
    Livewire::test(ListFailedJobs::class)->callTableAction('retry', $job);

    expect(FailedJob::count())->toBe(0)
        ->and(DB::table('jobs')->count())->toBe(1);
});

test('a failed job can be deleted', function () {
    $job = failedJob();

    $this->actingAs(filamentUser(['queue.edit']));
    Livewire::test(ListFailedJobs::class)->callTableAction('delete', $job);

    expect(FailedJob::count())->toBe(0)->and(DB::table('jobs')->count())->toBe(0);
});

test('the sidebar count is refreshed after an action and on every poll', function () {
    $job = failedJob();

    $this->actingAs(filamentUser(['queue.edit']));
    Livewire::test(ListFailedJobs::class)
        ->callTableAction('delete', $job)
        ->assertDispatched('refresh-sidebar');
    Livewire::test(ListQueueJobs::class)
        ->call('$refresh')
        ->assertDispatched('refresh-sidebar');
});

test('only Superadmins get the notification bell', function (UserRoles $role, bool $shown) {
    $response = $this->actingAs(filamentUser(role: $role))->get('/admin');

    $response->assertOk();
    $shown
        ? $response->assertSeeLivewire(DatabaseNotifications::class)
        : $response->assertDontSeeLivewire(DatabaseNotifications::class);
})->with([
    'Superadmin' => [UserRoles::SUPER, true],
    'Administrator' => [UserRoles::ADMIN, false],
]);
