<?php

use App\Enums\PublicationStatus;
use App\Filament\Resources\Mills\Pages\CreateMill;
use App\Filament\Resources\Mills\Pages\EditMill;
use App\Filament\Resources\Mills\Pages\ListMills;
use App\Filament\Resources\Mills\Pages\ViewMill;
use App\Jobs\GeocodeMill;
use App\Models\Mill;
use App\Models\MillType;
use App\Models\WoodSpecies;
use App\Support\ActivitySource;
use Filament\Events\ServingFilament;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Bus;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

/**
 * The Mill resource.
 */
beforeEach(function () {
    Filament::setCurrentPanel('admin');
    // what DispatchServingFilamentEvent does on real panel requests (Livewire::test() skips panel middleware)
    ServingFilament::dispatch();
    Bus::fake([GeocodeMill::class]);

    $this->georgia = namedState('Georgia', 'GA');
    $this->alabama = namedState('Alabama', 'AL');
});

function millIn(int $stateId, string $name, PublicationStatus $status = PublicationStatus::Approved, array $attributes = []): Mill
{
    return makePendingMill(['mill_name' => $name, 'state_id' => $stateId, 'status' => $status, ...$attributes]);
}

describe('list', function () {
    it('includes pending mills, which the public site hides', function () {
        $pending = millIn($this->georgia->id, 'Pending Mill', PublicationStatus::Pending);
        $this->actingAs(filamentUser(['mills.see']));

        expect(Mill::find($pending->id))->toBeNull();
        Livewire::test(ListMills::class)->assertCanSeeTableRecords([$pending]);
    });

    it('filters by state and by status', function () {
        $ga = millIn($this->georgia->id, 'GA Mill');
        $al = millIn($this->alabama->id, 'AL Mill');
        $alPending = millIn($this->alabama->id, 'AL Pending', PublicationStatus::Pending);
        $this->actingAs(filamentUser(['mills.see']));

        Livewire::test(ListMills::class)
            ->filterTable('state_id', $this->alabama->id)
            ->assertCanSeeTableRecords([$al, $alPending])
            ->assertCanNotSeeTableRecords([$ga])
            ->filterTable('status', PublicationStatus::Pending->value)
            ->assertCanSeeTableRecords([$alPending])
            ->assertCanNotSeeTableRecords([$ga, $al]);
    });

    it('searches by name', function () {
        $oak = millIn($this->georgia->id, 'Oak Ridge Lumber');
        $pine = millIn($this->georgia->id, 'Pine Valley Pulp');
        $this->actingAs(filamentUser(['mills.see']));

        Livewire::test(ListMills::class)
            ->searchTable('Oak Ridge')
            ->assertCanSeeTableRecords([$oak])
            ->assertCanNotSeeTableRecords([$pine]);
    });
});

describe('permissions', function () {
    it('lets mills.see view but not create or edit', function () {
        $mill = millIn($this->georgia->id, 'Viewable Mill');
        $this->actingAs(filamentUser(['mills.see']));

        $this->get("/admin/mills/{$mill->id}")->assertOk()->assertSee('Viewable Mill');
        $this->get('/admin/mills/create')->assertForbidden();
        $this->get("/admin/mills/{$mill->id}/edit")->assertForbidden();
    });

    it('gives mills.see no bulk delete', function () {
        millIn($this->georgia->id, 'Undeletable Mill');
        $this->actingAs(filamentUser(['mills.see']));

        Livewire::test(ListMills::class)->assertTableBulkActionHidden('delete');
    });

    it('hides mills from users without mills permissions', function () {
        $this->actingAs(filamentUser(['faqs.edit']));

        $this->get('/admin/mills')->assertForbidden();
    });
});

describe('editing', function () {
    it('approves a pending mill', function () {
        $mill = millIn($this->georgia->id, 'Pending Mill', PublicationStatus::Pending);
        $this->actingAs(filamentUser(['mills.edit']));

        Livewire::test(EditMill::class, ['record' => $mill->getRouteKey()])
            ->fillForm(['status' => PublicationStatus::Approved])
            ->call('save')
            ->assertHasNoFormErrors();

        expect(Mill::find($mill->id)?->status)->toBe(PublicationStatus::Approved);
    });

    it('requires a mill name', function () {
        $this->actingAs(filamentUser(['mills.edit']));

        Livewire::test(CreateMill::class)
            ->fillForm(['mill_name' => ''])
            ->call('create')
            ->assertHasFormErrors(['mill_name' => 'required']);
    });

    it('logs mill type and wood species changes as an admin edit by the user', function () {
        $sawmill = MillType::factory()->create(['name' => 'Sawmill']);
        $pine = WoodSpecies::factory()->create(['name' => 'Pine']);
        $mill = millIn($this->georgia->id, 'Logged Mill', attributes: ['latitude' => 33.9, 'longitude' => -83.3]);
        $user = filamentUser(['mills.edit']);
        $this->actingAs($user);

        Livewire::test(EditMill::class, ['record' => $mill->getRouteKey()])
            ->fillForm(['millTypes' => [$sawmill->id], 'woodSpecies' => [$pine->id]])
            ->call('save')
            ->assertHasNoFormErrors();

        $activity = Activity::query()->where('description', 'like', 'updated mill types%')->latest('id')->first();

        expect($mill->millTypes()->pluck('name')->all())->toBe(['Sawmill'])
            ->and($activity)->not->toBeNull()
            ->and($activity->log_name)->toBe(ActivitySource::ADMIN)
            ->and($activity->causer?->is($user))->toBeTrue()
            ->and($activity->attribute_changes['attributes'])->toBe(['millTypes' => 'Sawmill', 'woodSpecies' => 'Pine']);
    });

    it('records the Filament user as causer on ordinary field edits', function () {
        $mill = millIn($this->georgia->id, 'Old Name', attributes: ['latitude' => 33.9, 'longitude' => -83.3]);
        $user = filamentUser(['mills.edit']);
        $this->actingAs($user);

        Livewire::test(EditMill::class, ['record' => $mill->getRouteKey()])
            ->fillForm(['mill_name' => 'New Name'])
            ->call('save')
            ->assertHasNoFormErrors();

        $activity = Activity::query()->where('subject_id', $mill->id)->where('subject_type', $mill->getMorphClass())->latest('id')->first();

        expect($activity->log_name)->toBe(ActivitySource::ADMIN)
            ->and($activity->causer?->is($user))->toBeTrue();
    });
});

it('doesn\'t log a web-guard user outside the panel as an admin', function () {
    Filament::setServingStatus(false);
    $this->actingAs(filamentUser(['mills.edit']));

    // web in a real request; system here because tests run in the console
    expect(ActivitySource::current())->not->toBe(ActivitySource::ADMIN);
});

describe('geocoding', function () {
    it('geocodes a new mill without coordinates', function () {
        $this->actingAs(filamentUser(['mills.edit']));

        Livewire::test(CreateMill::class)
            ->fillForm([
                'mill_name' => 'New Filament Mill',
                'physical_address' => '123 Timber Rd',
                'physical_city' => 'Athens',
                'state_id' => $this->georgia->id,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        Bus::assertDispatched(GeocodeMill::class, fn (GeocodeMill $job) => $job->mill->mill_name === 'New Filament Mill' && ! $job->allowFailures);
    });

    it('does not geocode a new mill that has an address and coordinates', function () {
        $this->actingAs(filamentUser(['mills.edit']));

        Livewire::test(CreateMill::class)
            ->fillForm([
                'mill_name' => 'Located Mill',
                'physical_address' => '123 Timber Rd',
                'latitude' => 33.95,
                'longitude' => -83.38,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        Bus::assertNotDispatched(GeocodeMill::class);
    });

    it('geocodes when the address changes', function () {
        $mill = millIn($this->georgia->id, 'Moving Mill', attributes: ['physical_address' => '1 Old Rd', 'latitude' => 33.95, 'longitude' => -83.38]);
        $this->actingAs(filamentUser(['mills.edit']));

        Livewire::test(EditMill::class, ['record' => $mill->getRouteKey()])
            ->fillForm(['physical_address' => '9 New St'])
            ->call('save')
            ->assertHasNoFormErrors();

        Bus::assertDispatched(GeocodeMill::class, fn (GeocodeMill $job) => $job->mill->is($mill));
    });

    it('does not send a mill with neither address nor coordinates to be marked invalid', function () {
        $this->actingAs(filamentUser(['mills.edit']));

        Livewire::test(CreateMill::class)
            ->fillForm(['mill_name' => 'Nowhere Mill'])
            ->call('create')
            ->assertHasNoFormErrors();

        Bus::assertNotDispatched(GeocodeMill::class);
    });
});

describe('looking up locations', function () {
    beforeEach(function () {
        $located = ['physical_address' => '1 Timber Rd', 'physical_city' => 'Athens', 'latitude' => 33.95, 'longitude' => -83.38];
        $this->located = millIn($this->georgia->id, 'Located Mill', attributes: $located);
        $this->unlocated = millIn($this->georgia->id, 'Unlocated Mill', attributes: ['physical_address' => '2 Timber Rd', 'physical_city' => 'Athens']);
        $this->nowhere = millIn($this->georgia->id, 'Nowhere Mill');
    });

    it('queues a fresh lookup from the view page, even for a mill that looks fine, without logging it', function () {
        $this->actingAs(filamentUser(['mills.edit']));
        $activities = Activity::count();

        Livewire::test(ViewMill::class, ['record' => $this->located->getRouteKey()])
            ->callAction('lookUpLocation')
            ->assertNotified('Location lookup queued');

        expect($this->located->fresh()->needs_geocode)->toBeTrue()
            ->and(Activity::count())->toBe($activities);
        Bus::assertDispatched(GeocodeMill::class, fn (GeocodeMill $job) => $job->mill->is($this->located) && ! $job->allowFailures);
    });

    it('is on the edit page too', function () {
        $this->actingAs(filamentUser(['mills.edit']));

        Livewire::test(EditMill::class, ['record' => $this->unlocated->getRouteKey()])
            ->assertActionVisible('lookUpLocation');
    });

    it('isn\'t offered for a mill with neither address nor coordinates', function () {
        $this->actingAs(filamentUser(['mills.edit']));

        Livewire::test(ViewMill::class, ['record' => $this->nowhere->getRouteKey()])
            ->assertActionHidden('lookUpLocation');
    });

    it('needs mills.edit', function () {
        $this->actingAs(filamentUser(['mills.see']));

        Livewire::test(ViewMill::class, ['record' => $this->located->getRouteKey()])
            ->assertActionHidden('lookUpLocation');
        Livewire::test(ListMills::class)
            ->assertTableBulkActionHidden('lookUpLocations');
    });

    it('queues the selected mills from the list, skipping any with nothing to look up', function () {
        $this->actingAs(filamentUser(['mills.edit']));

        Livewire::test(ListMills::class)
            ->callTableBulkAction('lookUpLocations', [$this->located, $this->unlocated, $this->nowhere])
            ->assertNotified('Location lookups queued for 2 mills');

        Bus::assertDispatchedTimes(GeocodeMill::class, 2);
        Bus::assertNotDispatched(GeocodeMill::class, fn (GeocodeMill $job) => $job->mill->is($this->nowhere));
        expect($this->nowhere->fresh()->needs_geocode)->toBeFalse();
    });
});

describe('state agents', function () {
    beforeEach(function () {
        $this->mine = millIn($this->georgia->id, 'Georgia Mill');
        $this->theirs = millIn($this->alabama->id, 'Alabama Mill');
        $this->actingAs(filamentStateAgent($this->georgia->id, ['mills.edit']));
    });

    it('lists only the agent\'s state, without the state filter', function () {
        Livewire::test(ListMills::class)
            ->assertCanSeeTableRecords([$this->mine])
            ->assertCanNotSeeTableRecords([$this->theirs])
            ->assertTableFilterHidden('state_id');
    });

    it('404s on another state\'s mill', function () {
        $this->get("/admin/mills/{$this->theirs->id}")->assertNotFound();
        $this->get("/admin/mills/{$this->theirs->id}/edit")->assertNotFound();
    });

    it('creates mills in the agent\'s state', function () {
        Livewire::test(CreateMill::class)
            ->assertFormFieldDisabled('state_id')
            ->fillForm(['mill_name' => 'Agent Mill'])
            ->call('create')
            ->assertHasNoFormErrors();

        expect(Mill::withoutGlobalScopes()->where('mill_name', 'Agent Mill')->value('state_id'))->toBe($this->georgia->id);
    });

    it('rejects another state on create', function () {
        Livewire::test(CreateMill::class)
            ->fillForm(['mill_name' => 'Sneaky Mill', 'state_id' => $this->alabama->id])
            ->call('create')
            ->assertHasFormErrors(['state_id']);

        expect(Mill::withoutGlobalScopes()->where('mill_name', 'Sneaky Mill')->exists())->toBeFalse();
    });

    it('cannot move a mill to another state', function () {
        Livewire::test(EditMill::class, ['record' => $this->mine->getRouteKey()])
            ->fillForm(['state_id' => $this->alabama->id])
            ->call('save');

        expect(Mill::withoutGlobalScopes()->find($this->mine->id)->state_id)->toBe($this->georgia->id);
    });
});
