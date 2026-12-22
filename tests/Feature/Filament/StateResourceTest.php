<?php

use App\Filament\Resources\States\Pages\EditState;
use App\Filament\Resources\States\Pages\ListStates;
use App\Models\Mill;
use App\Models\State;
use App\Models\StateEconomicImpact;
use App\Models\StateForestOverview;
use App\Models\StateForestryAgency;
use App\Models\StatePage;
use Filament\Events\ServingFilament;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/**
 * Filament States: the state's own fields plus its page sections as tabs, and the State Agent rules.
 */
beforeEach(function () {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    ServingFilament::dispatch();
    $this->georgia = State::factory()->create(['name' => 'Georgia', 'abbreviation' => 'GA']);
    $this->florida = State::factory()->create(['name' => 'Florida', 'abbreviation' => 'FL']);
    $this->idaho = State::factory()->create(['name' => 'Idaho', 'abbreviation' => 'ID']);
    Mill::factory()->for($this->georgia)->create();
    Mill::factory()->for($this->florida)->create();
});

test('the list needs states.* or state_pages.edit', function () {
    $this->actingAs(filamentUser(['mills.see']))->get('/admin/states')->assertForbidden();
    $this->actingAs(filamentUser(['states.see']))->get('/admin/states')->assertOk();
    $this->actingAs(filamentStateAgent($this->georgia->id, ['state_pages.edit']))->get('/admin/states')->assertOk();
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

    $this->get("/admin/states/{$this->georgia->id}/edit")->assertOk();
    $this->get("/admin/states/{$this->florida->id}/edit")->assertNotFound();
    $this->get('/admin/states/create')->assertForbidden();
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
    // The form's FileUpload drops a stored value whose file is missing from the disk, so saving would
    // null hero_img_dt. Without a fake disk the file only existed in a developer's gitignored
    // storage/app/public, and the test failed on CI. Fake the disk and put the file there ourselves.
    Storage::fake('public');
    Storage::disk('public')->put('statehero-ga-LEXN.png', UploadedFile::fake()->image('hero.png')->getContent());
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

test('replacing or removing the hero image deletes the old file', function () {
    Storage::fake('public');
    Storage::disk('public')->put('old-hero.png', 'old');
    StatePage::factory()->for($this->georgia)->create(['hero_img_dt' => 'old-hero.png']);
    $this->actingAs(filamentUser(['states.edit', 'state_pages.edit']));

    Livewire::test(EditState::class, ['record' => $this->georgia->getRouteKey()])
        // fillForm adds to the upload's state; clear the old file first, as removing it in the UI does
        ->set('data.statePage.hero_img_dt', [])
        ->fillForm(['statePage.hero_img_dt' => UploadedFile::fake()->image('new-hero.png')])
        ->call('save')
        ->assertHasNoFormErrors();

    $newPath = StatePage::sole()->hero_img_dt;
    expect($newPath)->not->toBe('old-hero.png');
    Storage::disk('public')->assertMissing('old-hero.png');
    Storage::disk('public')->assertExists($newPath);

    Livewire::test(EditState::class, ['record' => $this->georgia->getRouteKey()])
        ->set('data.statePage.hero_img_dt', [])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(StatePage::sole()->hero_img_dt)->toBeNull();
    Storage::disk('public')->assertMissing($newPath);
});

test('saving without touching the hero image keeps the file', function () {
    Storage::fake('public');
    Storage::disk('public')->put('hero.png', 'img');
    StatePage::factory()->for($this->georgia)->create(['hero_img_dt' => 'hero.png']);
    $this->actingAs(filamentUser(['states.edit', 'state_pages.edit']));

    Livewire::test(EditState::class, ['record' => $this->georgia->getRouteKey()])
        ->set('data.statePage.hero_headline', 'Changed')
        ->call('save')
        ->assertHasNoFormErrors();

    Storage::disk('public')->assertExists('hero.png');
});

describe('forest overview', function () {
    test('a State Agent with only the forest overview permission gets that tab', function () {
        $this->actingAs(filamentStateAgent($this->georgia->id, ['state_forest_overviews.edit']));

        Livewire::test(EditState::class, ['record' => $this->georgia->getRouteKey()])
            ->assertFormFieldVisible('stateForestOverview.headline')
            ->assertFormFieldHidden('statePage.hero_headline')
            ->set('data.stateForestOverview.headline', 'Georgia forests')
            ->set('data.stateForestOverview.stat_1_label', 'Forested acres')
            ->set('data.stateForestOverview.stat_1_value', '24.8M')
            ->call('save')
            ->assertHasNoFormErrors();

        expect(StateForestOverview::sole())
            ->state_id->toBe($this->georgia->id)
            ->headline->toBe('Georgia forests')
            ->stat_1_label->toBe('Forested acres')
            ->stat_1_value->toBe('24.8M')
            ->and(StatePage::count())->toBe(0);
    });

    test('replacing the image deletes the old file', function () {
        Storage::fake('public');
        Storage::disk('public')->put('old-overview.png', 'old');
        StateForestOverview::factory()->for($this->georgia)->create(['image' => 'old-overview.png']);
        $this->actingAs(filamentUser(['states.edit', 'state_forest_overviews.edit']));

        Livewire::test(EditState::class, ['record' => $this->georgia->getRouteKey()])
            ->set('data.stateForestOverview.image', [])
            ->fillForm(['stateForestOverview.image' => UploadedFile::fake()->image('new-overview.png')])
            ->call('save')
            ->assertHasNoFormErrors();

        $newPath = StateForestOverview::sole()->image;
        expect($newPath)->not->toBe('old-overview.png');
        Storage::disk('public')->assertMissing('old-overview.png');
        Storage::disk('public')->assertExists($newPath);
    });
});

test('economic impact and forestry agency save to their own records', function () {
    $this->actingAs(filamentStateAgent($this->georgia->id, ['state_economic_impacts.edit', 'state_forestry_agencies.edit']));

    Livewire::test(EditState::class, ['record' => $this->georgia->getRouteKey()])
        ->assertFormFieldHidden('stateForestOverview.headline')
        ->set('data.stateEconomicImpact.headline', 'A $40B industry')
        ->set('data.stateEconomicImpact.stat_3_value', '140,000 jobs')
        ->set('data.stateForestryAgency.headline', 'Georgia Forestry Commission')
        ->set('data.stateForestryAgency.cta_1_url', 'https://gatrees.org')
        ->set('data.stateForestryAgency.assistance_copy', 'Call your county forester.')
        ->call('save')
        ->assertHasNoFormErrors();

    expect(StateEconomicImpact::sole())
        ->state_id->toBe($this->georgia->id)
        ->headline->toBe('A $40B industry')
        ->stat_3_value->toBe('140,000 jobs')
        ->and(StateForestryAgency::sole())
        ->headline->toBe('Georgia Forestry Commission')
        ->cta_1_url->toBe('https://gatrees.org')
        ->assistance_copy->toBe('Call your county forester.')
        ->and(StateForestOverview::count())->toBe(0);
});

describe('layout', function () {
    test('the tabs follow the public state page, with each list in its tab and the settings last', function () {
        $this->actingAs(filamentUser([
            'states.edit', 'state_pages.edit', 'state_contacts.edit', 'state_forest_overviews.edit',
            'state_forest_types.edit', 'state_forest_products.edit', 'state_economic_impacts.edit',
            'state_forestry_agencies.edit', 'state_assistance_categories.edit', 'state_assistance_links.edit',
        ]));

        $this->get("/admin/states/{$this->georgia->id}/edit")
            ->assertOk()
            ->assertSeeInOrder([
                'Hero', 'Contacts', 'Forest Overview', 'Economic Impact', 'Forestry Agency', 'State',
                'Hero headline',
                'Contacts headline', 'Contacts',
                'Body', 'Forest Types', 'Forest Products',
                'Agency name / headline', 'Assistance Categories',
                'Abbreviation',
            ])
            // the lists' modals can't be nested in a form
            // the edit form isn't a <form> (the user menu's logout form is the only one)
            ->assertDontSee('wire:submit="save"', false);
    });

    test('the create page only has the state settings', function () {
        $this->actingAs(filamentUser(['states.edit', 'state_pages.edit', 'state_contacts.edit']));

        $this->get('/admin/states/create')
            ->assertOk()
            ->assertSee('Abbreviation')
            ->assertDontSee('Hero headline')
            ->assertDontSee('Contacts headline');
    });

    test('a State Agent with only the contacts permission gets just the contacts list', function () {
        $this->actingAs(filamentStateAgent($this->georgia->id, ['state_contacts.edit']));

        $this->get("/admin/states/{$this->georgia->id}/edit")
            ->assertOk()
            ->assertSee('Contacts')
            ->assertDontSee('Contacts headline')
            ->assertDontSee('Hero headline')
            ->assertDontSee('Forest Overview');
    });

    test('the contacts headline alone creates the state page', function () {
        $this->actingAs(filamentStateAgent($this->georgia->id, ['state_pages.edit']));

        Livewire::test(EditState::class, ['record' => $this->georgia->getRouteKey()])
            ->set('data.statePage.contacts_headline', 'Talk to us')
            ->call('save')
            ->assertHasNoFormErrors();

        expect(StatePage::sole())->contacts_headline->toBe('Talk to us')->hero_headline->toBeNull();
    });
});

describe('seo', function () {
    test('a State Agent sets their state page\'s SEO, and the public page uses it', function () {
        Storage::fake('public');
        $this->actingAs(filamentStateAgent($this->georgia->id, ['state_pages.edit']));

        Livewire::test(EditState::class, ['record' => $this->georgia->getRouteKey()])
            ->set('data.statePage.seo_title', 'Georgia timber')
            ->set('data.statePage.seo_description', 'Mills and resources across Georgia.')
            ->fillForm(['statePage.seo_image' => UploadedFile::fake()->image('share.png')])
            ->call('save')
            ->assertHasNoFormErrors();

        $page = StatePage::sole();
        expect($page->seo_image)->toStartWith('seo/');

        $this->get("/states/{$this->georgia->slug}")
            ->assertInertia(fn ($inertia) => $inertia
                ->where('pageSeo.title', 'Georgia timber')
                ->where('pageSeo.description', 'Mills and resources across Georgia.')
                ->where('pageSeo.image', url(Storage::disk('public')->url($page->seo_image))));
    });

    test('without overrides the public page keeps its defaults', function () {
        StatePage::factory()->for($this->georgia)->create(['hero_copy' => '<p>Pine everywhere.</p>']);

        $this->get("/states/{$this->georgia->slug}")
            ->assertInertia(fn ($inertia) => $inertia
                ->where('pageSeo.title', 'Georgia Forest Products')
                ->where('pageSeo.description', 'Pine everywhere.')
                ->where('pageSeo.image', null));
    });

    test('replacing the share image keeps the hero image', function () {
        Storage::fake('public');
        Storage::disk('public')->put('hero.png', 'hero');
        Storage::disk('public')->put('seo/old.png', 'old');
        StatePage::factory()->for($this->georgia)->create(['hero_img_dt' => 'hero.png', 'seo_image' => 'seo/old.png']);
        $this->actingAs(filamentUser(['states.edit', 'state_pages.edit']));

        Livewire::test(EditState::class, ['record' => $this->georgia->getRouteKey()])
            ->set('data.statePage.seo_image', [])
            ->fillForm(['statePage.seo_image' => UploadedFile::fake()->image('new.png')])
            ->call('save')
            ->assertHasNoFormErrors();

        Storage::disk('public')->assertMissing('seo/old.png');
        Storage::disk('public')->assertExists('hero.png');
        Storage::disk('public')->assertExists(StatePage::sole()->seo_image);
    });
});
