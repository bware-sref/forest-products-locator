<?php

use App\Filament\Resources\States\Pages\EditState;
use App\Filament\Resources\States\Pages\ListStates;
use App\Models\Mill;
use App\Models\State;
use App\Models\StatePage;
use Filament\Events\ServingFilament;
use Filament\Facades\Filament;
use Livewire\Livewire;

/**
 * Filament States: the state's own fields plus its page sections as tabs, and the State Agent rules.
 */
beforeEach(function () {
    Filament::setCurrentPanel(Filament::getPanel('filament'));
    ServingFilament::dispatch();
    $this->georgia = State::factory()->create(['name' => 'Georgia', 'abbreviation' => 'GA']);
    $this->florida = State::factory()->create(['name' => 'Florida', 'abbreviation' => 'FL']);
    $this->idaho = State::factory()->create(['name' => 'Idaho', 'abbreviation' => 'ID']);
    Mill::factory()->for($this->georgia)->create();
    Mill::factory()->for($this->florida)->create();
});

test('the list needs states.* or state_pages.edit', function () {
    $this->actingAs(filamentUser(['mills.see']))->get('/filament/states')->assertForbidden();
    $this->actingAs(filamentUser(['states.see']))->get('/filament/states')->assertOk();
    $this->actingAs(filamentStateAgent($this->georgia->id, ['state_pages.edit']))->get('/filament/states')->assertOk();
});

test('the list shows only states with mills by default', function () {
    $this->actingAs(filamentUser(['states.see']));

    Livewire::test(ListStates::class)
        ->assertCanSeeTableRecords([$this->georgia, $this->florida])
        ->assertCanNotSeeTableRecords([$this->idaho])
        ->removeTableFilter('has_mills')
        ->assertCanSeeTableRecords([$this->idaho]);
});

test('a State Agent sees and opens only their own state', function () {
    $this->actingAs(filamentStateAgent($this->georgia->id, ['state_pages.edit']));

    Livewire::test(ListStates::class)
        ->assertCanSeeTableRecords([$this->georgia])
        ->assertCanNotSeeTableRecords([$this->florida]);

    $this->get("/filament/states/{$this->georgia->id}/edit")->assertOk();
    $this->get("/filament/states/{$this->florida->id}/edit")->assertNotFound();
    $this->get('/filament/states/create')->assertForbidden();
});

test('a State Agent edits the page content but not the state itself', function () {
    $this->actingAs(filamentStateAgent($this->georgia->id, ['state_pages.edit']));

    Livewire::test(EditState::class, ['record' => $this->georgia->getRouteKey()])
        ->assertFormFieldDisabled('name')
        ->set('data.name', 'Tampered')
        ->set('data.statePage.hero_headline', 'Grow with Georgia')
        ->set('data.statePage.hero_copy', '<ul><li>Logistics</li></ul>')
        ->call('save')
        ->assertHasNoFormErrors();

    expect($this->georgia->fresh()->name)->toBe('Georgia');
    $page = $this->georgia->statePage()->first();
    expect($page->hero_headline)->toBe('Grow with Georgia')
        ->and($page->hero_copy)->toContain('<li>')
        ->and($page->hero_copy)->toContain('Logistics');
});

test('saving without page content does not create an empty page', function () {
    $this->actingAs(filamentUser(['states.edit', 'state_pages.edit']));

    Livewire::test(EditState::class, ['record' => $this->georgia->getRouteKey()])
        ->set('data.resource_summary', 'Pine country')
        ->call('save')
        ->assertHasNoFormErrors();

    expect($this->georgia->fresh()->resource_summary)->toBe('Pine country')
        ->and(StatePage::count())->toBe(0);
});

test('an existing page loads with its stored image and rich text', function () {
    StatePage::factory()->for($this->georgia)->create([
        'hero_headline' => 'Old headline',
        'hero_img_dt' => 'statehero-ga-LEXN.png',
        'hero_copy' => '<ul><li>Fast growing</li></ul>',
    ]);
    $this->actingAs(filamentUser(['states.edit', 'state_pages.edit']));

    Livewire::test(EditState::class, ['record' => $this->georgia->getRouteKey()])
        ->assertSet('data.statePage.hero_headline', 'Old headline')
        ->set('data.statePage.hero_headline', 'New headline')
        ->call('save')
        ->assertHasNoFormErrors();

    expect(StatePage::sole())
        ->hero_headline->toBe('New headline')
        ->hero_img_dt->toBe('statehero-ga-LEXN.png');
});
