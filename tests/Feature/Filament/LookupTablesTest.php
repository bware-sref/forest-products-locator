<?php

use App\Enums\PublicationStatus;
use App\Filament\Resources\Counties\CountyResource;
use App\Filament\Resources\Counties\Pages\CreateCounty;
use App\Filament\Resources\Counties\Pages\EditCounty;
use App\Filament\Resources\Counties\Pages\ListCounties;
use App\Filament\Resources\MillTypes\MillTypeResource;
use App\Filament\Resources\MillTypes\Pages\ManageMillTypes;
use App\Filament\Resources\WoodSpecies\Pages\ManageWoodSpecies;
use App\Filament\Resources\WoodSpecies\WoodSpeciesResource;
use App\Models\County;
use App\Models\Mill;
use App\Models\MillType;
use App\Models\State;
use App\Models\WoodSpecies;
use Filament\Actions\CreateAction;
use Filament\Actions\Testing\TestAction;
use Filament\Events\ServingFilament;
use Filament\Facades\Filament;
use Livewire\Livewire;

/**
 * Filament Mill Types, Wood Species and Counties: permissions, the State Agent rules, and the delete guards.
 */
beforeEach(function () {
    Filament::setCurrentPanel(Filament::getPanel('filament'));
    ServingFilament::dispatch();
    $this->georgia = State::factory()->create(['name' => 'Georgia', 'abbreviation' => 'GA']);
});

describe('mill types and wood species', function () {
    test('the list needs .see or .edit', function (string $path, string $table) {
        $this->actingAs(filamentUser(['mills.see']))->get("/filament/{$path}")->assertForbidden();
        $this->actingAs(filamentUser(["{$table}.see"]))->get("/filament/{$path}")->assertOk();
    })->with([
        'mill types' => ['mill-types', 'mill_types'],
        'wood species' => ['wood-species', 'wood_species'],
    ]);

    test('.see is read-only', function () {
        $type = MillType::factory()->create(['name' => 'Sawmill']);
        $this->actingAs(filamentUser(['mill_types.see']));

        Livewire::test(ManageMillTypes::class)
            ->assertCanSeeTableRecords([$type])
            ->assertActionHidden(CreateAction::class)
            ->assertActionHidden(TestAction::make('edit')->table($type))
            ->assertActionHidden(TestAction::make('delete')->table($type));

        expect(MillTypeResource::canDeleteAny())->toBeFalse();
    });

    test('an editor can add, rename and delete one, and names must be unique', function () {
        $this->actingAs(filamentUser(['mill_types.edit']));
        MillType::factory()->create(['name' => 'Sawmill']);

        Livewire::test(ManageMillTypes::class)
            ->callAction(CreateAction::class, ['name' => 'Sawmill'])
            ->assertHasActionErrors(['name' => 'unique']);
        Livewire::test(ManageMillTypes::class)
            ->callAction(CreateAction::class, ['name' => 'Pellet Plant'])
            ->assertHasNoActionErrors();
        $pellet = MillType::where('name', 'Pellet Plant')->sole();

        // saving without changing the name isn't a duplicate of itself
        Livewire::test(ManageMillTypes::class)
            ->callAction(TestAction::make('edit')->table($pellet), ['name' => 'Pellet Plant'])
            ->assertHasNoActionErrors();
        Livewire::test(ManageMillTypes::class)
            ->callAction(TestAction::make('edit')->table($pellet), ['name' => 'Pellet Mill'])
            ->assertHasNoActionErrors();
        expect($pellet->fresh()->name)->toBe('Pellet Mill');

        Livewire::test(ManageMillTypes::class)
            ->callAction(TestAction::make('delete')->table($pellet), []);
        expect(MillType::find($pellet->id))->toBeNull();
    });

    test('a State Agent can add one but not edit or delete any', function (string $page, string $resource, string $model, string $table) {
        $record = $model::factory()->create(['name' => 'Existing']);
        $this->actingAs(filamentStateAgent($this->georgia->id, ["{$table}.edit"]));

        Livewire::test($page)
            ->assertActionVisible(CreateAction::class)
            ->assertActionHidden(TestAction::make('edit')->table($record))
            ->assertActionHidden(TestAction::make('delete')->table($record))
            ->callAction(CreateAction::class, ['name' => 'Added By Agent'])
            ->assertHasNoActionErrors();

        expect($model::where('name', 'Added By Agent')->exists())->toBeTrue()
            ->and($resource::canEdit($record))->toBeFalse()
            ->and($resource::canDelete($record))->toBeFalse()
            ->and($resource::canDeleteAny())->toBeFalse();
    })->with([
        'mill types' => [ManageMillTypes::class, MillTypeResource::class, MillType::class, 'mill_types'],
        'wood species' => [ManageWoodSpecies::class, WoodSpeciesResource::class, WoodSpecies::class, 'wood_species'],
    ]);

    test('the mills column and delete warning count unpublished mills too', function () {
        $type = MillType::factory()->create(['name' => 'Sawmill']);
        $published = Mill::factory()->for($this->georgia)->create();
        $pending = Mill::factory()->for($this->georgia)->create(['status' => PublicationStatus::Pending]);
        $type->mills()->attach([$published->id, $pending->id]);
        $this->actingAs(filamentUser(['mill_types.edit']));

        Livewire::test(ManageMillTypes::class)
            ->assertTableColumnStateSet('mills_count', 2, $type)
            ->mountAction(TestAction::make('delete')->table($type))
            ->assertMountedActionModalSee('This removes it from 2 mills.');
    });

    test('the list sorts by any column despite the name-ordering scope', function () {
        $a = MillType::factory()->create(['name' => 'Alpha']);
        $z = MillType::factory()->create(['name' => 'Zulu']);
        $z->mills()->attach(Mill::factory()->for($this->georgia)->create());
        $this->actingAs(filamentUser(['mill_types.see']));

        Livewire::test(ManageMillTypes::class)
            ->sortTable('mills_count', 'desc')
            ->assertCanSeeTableRecords([$z, $a], inOrder: true);
    });
});

describe('counties', function () {
    test('the list needs counties.see or counties.edit', function () {
        $this->actingAs(filamentUser(['mills.see']))->get('/filament/counties')->assertForbidden();
        $this->actingAs(filamentUser(['counties.see']))->get('/filament/counties')->assertOk();
    });

    test('an editor can create and edit a county, including its state code', function () {
        $this->actingAs(filamentUser(['counties.edit']));

        Livewire::test(CreateCounty::class)
            ->fillForm(['name' => 'Clarke', 'state_id' => $this->georgia->id, 'state_code' => '13', 'fips_code' => '059'])
            ->call('create')
            ->assertHasNoFormErrors();
        $county = County::where('name', 'Clarke')->sole();
        expect($county->state_code)->toBe('13')->and($county->fips_code)->toBe('059');

        Livewire::test(EditCounty::class, ['record' => $county->getKey()])
            ->fillForm(['full_name' => 'Clarke County', 'state_code' => '13'])
            ->call('save')
            ->assertHasNoFormErrors();
        expect($county->fresh()->full_name)->toBe('Clarke County');
    });

    test('a county with mills, published or not, can\'t be deleted, because its mills would go with it', function () {
        $county = County::factory()->create(['state_id' => $this->georgia->id, 'name' => fake()->unique()->lastName()]);
        Mill::factory()->for($this->georgia)->create(['county_id' => $county->id, 'status' => PublicationStatus::Pending]);
        $empty = County::factory()->create(['state_id' => $this->georgia->id, 'name' => fake()->unique()->lastName()]);
        $this->actingAs(filamentUser(['counties.edit']));

        expect(CountyResource::canDelete($county))->toBeFalse()
            ->and(CountyResource::canDelete($empty))->toBeTrue()
            ->and(CountyResource::canDeleteAny())->toBeTrue();

        Livewire::test(ListCounties::class)
            ->assertActionHidden(TestAction::make('delete')->table($county))
            ->assertActionVisible(TestAction::make('delete')->table($empty));
    });

    test('.see is read-only', function () {
        $county = County::factory()->create(['state_id' => $this->georgia->id, 'name' => fake()->unique()->lastName()]);
        $this->actingAs(filamentUser(['counties.see']));

        $this->get("/filament/counties/{$county->id}")->assertOk();
        $this->get("/filament/counties/{$county->id}/edit")->assertForbidden();
        $this->get('/filament/counties/create')->assertForbidden();
    });

    test('a State Agent with counties.edit only sees and saves their own state\'s counties', function () {
        $alabama = State::factory()->create(['name' => 'Alabama', 'abbreviation' => 'AL']);
        $mine = County::factory()->create(['state_id' => $this->georgia->id, 'name' => 'Clarke']);
        $theirs = County::factory()->create(['state_id' => $alabama->id, 'name' => 'Baldwin']);
        $this->actingAs(filamentStateAgent($this->georgia->id, ['counties.edit']));

        Livewire::test(ListCounties::class)
            ->assertCanSeeTableRecords([$mine])
            ->assertCanNotSeeTableRecords([$theirs]);
        $this->get("/filament/counties/{$theirs->id}/edit")->assertNotFound();

        // the state select is fixed to theirs; a new county lands in their state
        Livewire::test(CreateCounty::class)
            ->assertFormFieldDisabled('state_id')
            ->fillForm(['name' => 'Oconee'])
            ->call('create')
            ->assertHasNoFormErrors();
        expect(County::where('name', 'Oconee')->sole()->state_id)->toBe($this->georgia->id);

        // a tampered state is refused
        Livewire::test(CreateCounty::class)
            ->fillForm(['name' => 'Sneaky', 'state_id' => $alabama->id])
            ->call('create')
            ->assertHasFormErrors(['state_id']);
        expect(County::where('name', 'Sneaky')->exists())->toBeFalse();
    });
});
