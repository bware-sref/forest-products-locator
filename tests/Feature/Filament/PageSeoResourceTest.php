<?php

use App\Filament\Resources\PageSeos\Pages\ManagePageSeos;
use App\Models\PageSeo;
use Filament\Actions\CreateAction;
use Filament\Actions\Testing\TestAction;
use Filament\Events\ServingFilament;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/**
 * Filament Page SEO: overrides of a static page's title, description and share image, one per page.
 */
beforeEach(function () {
    Filament::setCurrentPanel(Filament::getPanel('filament'));
    ServingFilament::dispatch();
});

test('the list needs page_seos.see or .edit', function () {
    $this->actingAs(filamentUser(['faqs.edit']))->get('/filament/page-seo')->assertForbidden();
    $this->actingAs(filamentUser(['page_seos.see']))->get('/filament/page-seo')->assertOk();
});

test('the list shows page labels, and defaults for blank fields', function () {
    PageSeo::factory()->create(['route_name' => 'mill-map', 'title' => 'Find a mill', 'description' => null, 'og_image' => null]);
    $this->actingAs(filamentUser(['page_seos.see']));

    $this->get('/filament/page-seo')
        ->assertSee('Mill Map')
        ->assertSee('Find a mill')
        ->assertSee('Default');
});

test('page_seos.see can look but not change anything', function () {
    $seo = PageSeo::factory()->create(['route_name' => 'home']);
    $this->actingAs(filamentUser(['page_seos.see']));

    Livewire::test(ManagePageSeos::class)
        ->assertActionHidden(CreateAction::class)
        ->assertActionHidden(TestAction::make('edit')->table($seo))
        ->assertActionHidden(TestAction::make('delete')->table($seo));
});

test('an override is created and used by the page', function () {
    $this->actingAs(filamentUser(['page_seos.edit']));

    Livewire::test(ManagePageSeos::class)
        ->callAction(CreateAction::class, ['route_name' => 'faqs', 'title' => 'Questions', 'description' => 'Answers'])
        ->assertHasNoFormErrors();

    expect(PageSeo::resolve('faqs', 'FAQs'))
        ->title->toBe('Questions')
        ->description->toBe('Answers')
        ->image->toBeNull();
});

test('a page can only have one override', function () {
    PageSeo::factory()->create(['route_name' => 'home']);
    $this->actingAs(filamentUser(['page_seos.edit']));

    Livewire::test(ManagePageSeos::class)
        ->callAction(CreateAction::class, ['route_name' => 'home', 'title' => 'Again'])
        ->assertHasFormErrors(['route_name']);

    expect(PageSeo::count())->toBe(1);
});

test('editing keeps the page and changes the override; pages not on the list are refused', function () {
    $seo = PageSeo::factory()->create(['route_name' => 'contact', 'title' => 'Old']);
    $this->actingAs(filamentUser(['page_seos.edit']));

    Livewire::test(ManagePageSeos::class)
        ->callAction(TestAction::make('edit')->table($seo), ['title' => 'Get in touch'])
        ->assertHasNoFormErrors();

    expect($seo->fresh())->route_name->toBe('contact')->title->toBe('Get in touch');

    Livewire::test(ManagePageSeos::class)
        ->callAction(CreateAction::class, ['route_name' => 'mills.show'])
        ->assertHasFormErrors(['route_name']);
});

describe('share image', function () {
    test('an uploaded image becomes the page\'s absolute share URL', function () {
        Storage::fake('public');
        $this->actingAs(filamentUser(['page_seos.edit']));

        Livewire::test(ManagePageSeos::class)
            ->callAction(CreateAction::class, ['route_name' => 'faqs', 'og_image' => UploadedFile::fake()->image('share.png', 1200, 630)])
            ->assertHasNoFormErrors();

        $path = PageSeo::sole()->og_image;
        expect($path)->toStartWith('seo/');
        Storage::disk('public')->assertExists($path);
        expect(PageSeo::resolve('faqs', 'FAQs')['image'])->toBe(url(Storage::disk('public')->url($path)));
    });

    test('replacing or deleting the image deletes the old file', function () {
        Storage::fake('public');
        Storage::disk('public')->put('seo/old.png', 'old');
        $seo = PageSeo::factory()->create(['route_name' => 'home', 'og_image' => 'seo/old.png']);
        $this->actingAs(filamentUser(['page_seos.edit']));

        Livewire::test(ManagePageSeos::class)
            ->mountAction(TestAction::make('edit')->table($seo))
            ->set('mountedActions.0.data.og_image', [])
            ->fillForm(['og_image' => UploadedFile::fake()->image('new.png')])
            ->callMountedAction()
            ->assertHasNoFormErrors();

        $newPath = $seo->fresh()->og_image;
        Storage::disk('public')->assertMissing('seo/old.png');
        Storage::disk('public')->assertExists($newPath);

        Livewire::test(ManagePageSeos::class)
            ->callAction(TestAction::make('delete')->table($seo));

        Storage::disk('public')->assertMissing($newPath);
    });

    test('older text values still resolve to absolute URLs', function () {
        expect(PageSeo::imageUrl(null))->toBeNull()
            ->and(PageSeo::imageUrl('https://cdn.example.com/a.png'))->toBe('https://cdn.example.com/a.png')
            ->and(PageSeo::imageUrl('/images/a.png'))->toBe(url('/images/a.png'))
            ->and(PageSeo::imageUrl('seo/a.png'))->toStartWith('http')->toEndWith('/storage/seo/a.png');
    });
});
