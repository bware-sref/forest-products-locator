<?php

use App\Filament\Resources\States\Pages\EditState;
use App\Filament\Resources\States\RelationManagers\StateAssistanceCategoriesRelationManager;
use App\Filament\Resources\States\RelationManagers\StateContactsRelationManager;
use App\Filament\Resources\States\RelationManagers\StateForestProductsRelationManager;
use App\Filament\Resources\States\RelationManagers\StateForestTypesRelationManager;
use App\Models\State;
use App\Models\StateAssistanceCategory;
use App\Models\StateAssistanceLink;
use App\Models\StateContact;
use App\Models\StateForestProduct;
use App\Models\StateForestType;
use Filament\Actions\CreateAction;
use Filament\Actions\Testing\TestAction;
use Filament\Events\ServingFilament;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/**
 * The many-per-state page sections, as relation managers on the state's edit page.
 */
beforeEach(function () {
    Filament::setCurrentPanel(Filament::getPanel('filament'));
    ServingFilament::dispatch();
    $this->georgia = State::factory()->create(['name' => 'Georgia', 'abbreviation' => 'GA']);
    $this->florida = State::factory()->create(['name' => 'Florida', 'abbreviation' => 'FL']);
});

function sectionManager(string $manager, State $state)
{
    return Livewire::test($manager, ['ownerRecord' => $state, 'pageClass' => EditState::class]);
}

test('a State Agent with only the contacts permission gets into their state and its contacts', function () {
    $this->actingAs(filamentStateAgent($this->georgia->id, ['state_contacts.edit']));

    $this->get("/filament/states/{$this->georgia->id}/edit")->assertOk();
    $this->get("/filament/states/{$this->florida->id}/edit")->assertNotFound();

    expect(StateContactsRelationManager::canViewForRecord($this->georgia, EditState::class))->toBeTrue()
        ->and(StateForestProductsRelationManager::canViewForRecord($this->georgia, EditState::class))->toBeFalse();
});

test('the list is in sort_weight order and only shows this state', function () {
    $second = StateForestProduct::factory()->for($this->georgia)->create(['label' => 'Pulpwood', 'sort_weight' => 20]);
    $first = StateForestProduct::factory()->for($this->georgia)->create(['label' => 'Sawtimber', 'sort_weight' => 10]);
    $other = StateForestProduct::factory()->for($this->florida)->create(['label' => 'Pine straw']);
    $this->actingAs(filamentUser(['states.edit', 'state_forest_products.edit']));

    sectionManager(StateForestProductsRelationManager::class, $this->georgia)
        ->assertCanSeeTableRecords([$first, $second], inOrder: true)
        ->assertCanNotSeeTableRecords([$other]);
});

test('a new row goes to the end, and dragging rewrites sort_weight', function () {
    $a = StateForestProduct::factory()->for($this->georgia)->create(['label' => 'A', 'sort_weight' => 10]);
    $b = StateForestProduct::factory()->for($this->georgia)->create(['label' => 'B', 'sort_weight' => 20]);
    $this->actingAs(filamentUser(['states.edit', 'state_forest_products.edit']));

    sectionManager(StateForestProductsRelationManager::class, $this->georgia)
        ->callAction(TestAction::make(CreateAction::class)->table(), ['label' => 'C'])
        ->assertHasNoFormErrors();

    $c = StateForestProduct::where('label', 'C')->sole();
    expect($c->state_id)->toBe($this->georgia->id)
        ->and($c->sort_weight)->toBe(21);

    sectionManager(StateForestProductsRelationManager::class, $this->georgia)
        ->call('reorderTable', [(string) $c->id, (string) $a->id, (string) $b->id]);

    expect($this->georgia->stateForestProducts()->pluck('label')->all())->toBe(['C', 'A', 'B']);
});

test('without the section permission, contacts are hidden and read-only', function () {
    $contact = StateContact::factory()->for($this->georgia)->create(['name' => 'Pat Forester']);
    $this->actingAs(filamentUser(['states.edit', 'state_contacts.see']));

    sectionManager(StateContactsRelationManager::class, $this->georgia)
        ->assertCanSeeTableRecords([$contact])
        ->assertActionHidden(TestAction::make(CreateAction::class)->table())
        ->assertActionHidden(TestAction::make('edit')->table($contact))
        ->assertActionHidden(TestAction::make('delete')->table($contact));

    expect(StateContactsRelationManager::canViewForRecord($this->georgia, EditState::class))->toBeTrue();
    $this->actingAs(filamentUser(['states.edit']));
    expect(StateContactsRelationManager::canViewForRecord($this->georgia, EditState::class))->toBeFalse();
});

test('editing a contact saves it', function () {
    $contact = StateContact::factory()->for($this->georgia)->create(['name' => 'Pat Forester']);
    $this->actingAs(filamentStateAgent($this->georgia->id, ['state_contacts.edit']));

    sectionManager(StateContactsRelationManager::class, $this->georgia)
        ->callAction(TestAction::make('edit')->table($contact), ['name' => 'Pat Ranger', 'email' => 'pat@example.com'])
        ->assertHasNoFormErrors();

    expect($contact->fresh())->name->toBe('Pat Ranger')->email->toBe('pat@example.com');
});

test('replacing or deleting a forest type icon deletes the file', function () {
    Storage::fake('public');
    Storage::disk('public')->put('old-icon.svg', '<svg/>');
    $type = StateForestType::factory()->for($this->georgia)->create(['title' => 'Longleaf', 'icon' => 'old-icon.svg']);
    $this->actingAs(filamentUser(['states.edit', 'state_forest_types.edit']));

    sectionManager(StateForestTypesRelationManager::class, $this->georgia)
        ->mountAction(TestAction::make('edit')->table($type))
        ->set('mountedActions.0.data.icon', [])
        ->fillForm(['icon' => UploadedFile::fake()->image('new-icon.png')])
        ->callMountedAction()
        ->assertHasNoFormErrors();

    $newIcon = $type->fresh()->icon;
    expect($newIcon)->not->toBe('old-icon.svg');
    Storage::disk('public')->assertMissing('old-icon.svg');
    Storage::disk('public')->assertExists($newIcon);

    sectionManager(StateForestTypesRelationManager::class, $this->georgia)
        ->callAction(TestAction::make('delete')->table($type));

    expect(StateForestType::count())->toBe(0);
    Storage::disk('public')->assertMissing($newIcon);
});

describe('assistance categories', function () {
    test('a category is created with its links, in order', function () {
        $this->actingAs(filamentStateAgent($this->georgia->id, ['state_assistance_categories.edit', 'state_assistance_links.edit']));

        sectionManager(StateAssistanceCategoriesRelationManager::class, $this->georgia)
            ->callAction(TestAction::make(CreateAction::class)->table(), [
                'title' => 'Financing',
                'links' => [
                    ['label' => 'Loans', 'url' => 'https://example.com/loans', 'description' => null],
                    ['label' => 'Grants', 'url' => 'https://example.com/grants', 'description' => 'Matching funds'],
                ],
            ])
            ->assertHasNoFormErrors();

        $category = StateAssistanceCategory::sole();
        expect($category->state_id)->toBe($this->georgia->id)
            ->and($category->links->pluck('label')->all())->toBe(['Loans', 'Grants'])
            ->and($category->links->pluck('sort_weight')->all())->toBe([1, 2]);
    });

    test('editing a category edits, adds and removes its links', function () {
        $category = StateAssistanceCategory::factory()->for($this->georgia)->create(['title' => 'Financing']);
        $keep = StateAssistanceLink::factory()->for($category, 'category')->create(['label' => 'Loans', 'sort_weight' => 1]);
        $drop = StateAssistanceLink::factory()->for($category, 'category')->create(['label' => 'Old', 'sort_weight' => 2]);
        $this->actingAs(filamentUser(['states.edit', 'state_assistance_categories.edit', 'state_assistance_links.edit']));

        sectionManager(StateAssistanceCategoriesRelationManager::class, $this->georgia)
            ->mountAction(TestAction::make('edit')->table($category))
            // replace the repeater's items outright (passing data to the action would add to them)
            ->set('mountedActions.0.data.links', [
                "record-{$keep->id}" => ['label' => 'Low-interest loans', 'url' => 'https://example.com/loans', 'description' => null],
                'new' => ['label' => 'Grants', 'url' => 'https://example.com/grants', 'description' => null],
            ])
            ->callMountedAction()
            ->assertHasNoFormErrors();

        expect($category->fresh()->links->pluck('label')->all())->toBe(['Low-interest loans', 'Grants'])
            ->and(StateAssistanceLink::find($drop->id))->toBeNull();
    });

    test('deleting a category deletes its links', function () {
        $category = StateAssistanceCategory::factory()->for($this->georgia)->create();
        StateAssistanceLink::factory()->for($category, 'category')->count(2)->create();
        $this->actingAs(filamentUser(['states.edit', 'state_assistance_categories.edit', 'state_assistance_links.edit']));

        sectionManager(StateAssistanceCategoriesRelationManager::class, $this->georgia)
            ->callAction(TestAction::make('delete')->table($category));

        expect(StateAssistanceCategory::count())->toBe(0)
            ->and(StateAssistanceLink::count())->toBe(0);
    });
});
