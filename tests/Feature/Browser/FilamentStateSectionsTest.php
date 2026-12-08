<?php

use App\Models\State;
use App\Models\StateContact;
use App\Models\StatePage;

/**
 * The state edit page's lists (relation managers) sit inside its tabs, and the form has no <form> wrapper so their
 * modals aren't nested in one. In a real browser: a list's create modal saves to the list, and the page's Save
 * still saves the form.
 */
beforeEach(function () {
    $this->georgia = State::factory()->create(['name' => 'Georgia', 'abbreviation' => 'GA']);
    $this->actingAs(filamentUser(['states.edit', 'state_pages.edit', 'state_contacts.edit']));
});

test('a contact added from the Contacts tab saves, and so does the page form', function () {
    $page = visit("/filament/states/{$this->georgia->id}/edit?tab=contacts::data::tab")
        ->assertSee('Contacts headline')
        ->fill('[id="form.statePage.contacts_headline"]', 'Talk to us')
        ->click('button[wire\\:click*="mountAction(\'create\'"]')
        ->assertSee('Create contact')
        ->fill('.fi-modal-window [wire\\:model="mountedActions.0.data.name"]', 'Pat Forester')
        ->click('.fi-modal-window button[type="submit"]')
        ->assertSee('Pat Forester');

    expect(StateContact::sole())->name->toBe('Pat Forester')->state_id->toBe($this->georgia->id);

    $page->click('button[wire\\:click="save"]')->assertSee('Saved');

    expect(StatePage::sole()->contacts_headline)->toBe('Talk to us');
});
