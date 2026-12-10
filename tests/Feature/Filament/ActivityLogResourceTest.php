<?php

use App\Filament\Resources\ActivityLogs\ActivityLogResource;
use App\Filament\Resources\ActivityLogs\Pages\ListActivityLogs;
use App\Filament\Resources\ActivityLogs\Pages\ViewActivityLog;
use App\Models\Mill;
use App\Models\MillType;
use App\Models\State;
use App\Support\ActivitySource;
use App\Support\RelationChanges;
use Filament\Events\ServingFilament;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

/**
 * Filament activity log: read-only, activity_log.see only, filterable, and each entry shows its changes.
 */
beforeEach(function () {
    Filament::setCurrentPanel('filament');
    ServingFilament::dispatch();
    $this->georgia = State::factory()->create(['name' => 'Georgia', 'abbreviation' => 'GA']);
});

test('the log needs activity_log.see', function () {
    $this->actingAs(filamentUser(['mills.edit']))->get('/filament/activity-log')->assertForbidden();
    $this->actingAs(filamentUser(['activity_log.see']))->get('/filament/activity-log')->assertOk();
});

test('it is read-only, even for someone with every other permission', function () {
    $this->actingAs(filamentUser(['activity_log.see', 'activity_log.edit']));
    $entry = activity()->log('something happened');

    // activity_log.edit isn't a permission anyone gets, but even with it there are no pages to change entries
    expect(ActivityLogResource::hasPage('create'))->toBeFalse()
        ->and(ActivityLogResource::hasPage('edit'))->toBeFalse();
    Livewire::test(ListActivityLogs::class)
        ->assertCanSeeTableRecords([$entry])
        ->assertTableBulkActionDoesNotExist('delete');
});

test('an admin\'s mill edit shows its source, who did it, and a link to the mill', function () {
    $mill = Mill::factory()->for($this->georgia)->create(['mill_name' => 'Old Name']);
    $editor = filamentUser(['activity_log.see', 'mills.see']);
    $this->actingAs($editor);
    ActivitySource::as(ActivitySource::ADMIN, fn () => $mill->update(['mill_name' => 'New Name']));
    $entry = Activity::where('subject_id', $mill->id)->where('event', 'updated')->sole();

    Livewire::test(ListActivityLogs::class)
        ->assertTableColumnFormattedStateSet('log_name', 'Admin', $entry)
        ->assertTableColumnStateSet('subject_type', "Mill #{$mill->id}", $entry)
        ->assertTableColumnStateSet('causer.name', $editor->name, $entry);

    expect(ActivityLogResource::recordUrl($entry))->toEndWith("/filament/mills/{$mill->id}");
});

test('an entry shows each changed field before and after', function () {
    $mill = Mill::factory()->for($this->georgia)->create(['mill_name' => 'Old Name']);
    $this->actingAs(filamentUser(['activity_log.see']));
    $mill->update(['mill_name' => 'New Name']);
    $entry = Activity::where('subject_id', $mill->id)->where('event', 'updated')->sole();

    expect(ActivityLogResource::changeRows($entry))->toContain(['field' => 'Mill Name', 'before' => 'Old Name', 'after' => 'New Name']);

    Livewire::test(ViewActivityLog::class, ['record' => $entry->getKey()])
        ->assertOk()
        ->assertSee('Old Name')
        ->assertSee('New Name');
});

test('relation changes and extra details show too', function () {
    $mill = Mill::factory()->for($this->georgia)->create();
    $type = MillType::factory()->create(['name' => 'Sawmill']);
    $this->actingAs(filamentUser(['activity_log.see']));

    $before = RelationChanges::snapshot($mill, ['millTypes']);
    $mill->millTypes()->sync([$type->id]);
    ActivitySource::as(ActivitySource::PUBLIC_SUBMISSION, fn () => RelationChanges::log($mill->fresh(), $before), ['mill_edit_id' => 42]);
    $entry = Activity::where('description', 'updated mill types')->sole();

    expect(ActivityLogResource::changeRows($entry))->toBe([['field' => 'Mill Types', 'before' => null, 'after' => 'Sawmill']])
        ->and(ActivityLogResource::detailRows($entry))->toBe([['key' => 'Mill Edit Id', 'value' => '42']]);

    $this->get("/filament/activity-log/{$entry->id}")->assertOk()->assertSee('Public submission')->assertSee('Sawmill');
});

test('a deleted record has no link', function () {
    $mill = Mill::factory()->for($this->georgia)->create();
    $this->actingAs(filamentUser(['activity_log.see', 'mills.see']));
    $mill->delete();
    $entry = Activity::where('subject_id', $mill->id)->where('event', 'deleted')->sole();

    expect(ActivityLogResource::recordUrl($entry))->toBeNull();
});

test('the list filters by source, record type, user and date', function () {
    // logged before anyone logs in: while the panel is serving, an entry with no causer gets the logged-in user
    $imported = activity()->useLog(ActivitySource::IMPORT)->log('import change');
    $old = activity()->log('old change');
    $old->forceFill(['created_at' => now()->subYear()])->save();
    $this->actingAs($me = filamentUser(['activity_log.see']));
    $mine = activity()->useLog(ActivitySource::ADMIN)->causedBy($me)->performedOn($this->georgia)->log('admin change');

    Livewire::test(ListActivityLogs::class)
        ->filterTable('log_name', ActivitySource::IMPORT)
        ->assertCanSeeTableRecords([$imported])
        ->assertCanNotSeeTableRecords([$mine]);

    Livewire::test(ListActivityLogs::class)
        ->filterTable('subject_type', State::class)
        ->assertCanSeeTableRecords([$mine])
        ->assertCanNotSeeTableRecords([$imported]);

    Livewire::test(ListActivityLogs::class)
        ->filterTable('causer_id', $me->id)
        ->assertCanSeeTableRecords([$mine])
        ->assertCanNotSeeTableRecords([$imported]);

    Livewire::test(ListActivityLogs::class)
        ->filterTable('created_at', ['from' => now()->subMonth()->toDateString()])
        ->assertCanSeeTableRecords([$mine, $imported])
        ->assertCanNotSeeTableRecords([$old]);
});
