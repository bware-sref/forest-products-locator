<?php

use App\Filament\Resources\PageSeos\Pages\ManagePageSeos;
use App\Filament\Support\UploadedFileName;
use App\Models\PageSeo;
use Filament\Actions\CreateAction;
use Filament\Events\ServingFilament;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/**
 * Uploads are stored under readable names (as Backpack stored them): the original name slugged, plus four random characters.
 */
test('the name is the slugged original name, four random characters and the lowercased extension', function () {
    expect(UploadedFileName::for(UploadedFile::fake()->create('Georgia Share Image.PNG')))
        ->toMatch('/^georgia-share-image-[A-Za-z0-9]{4}\.png$/');
});

test('two uploads with the same name get different names', function () {
    $file = UploadedFile::fake()->create('hero.jpg');

    $names = collect(range(1, 20))->map(fn () => UploadedFileName::for($file))->unique();

    expect($names)->toHaveCount(20);
});

test('a name with nothing to slug still gets a usable name', function () {
    expect(UploadedFileName::for(UploadedFile::fake()->create('日本.svg')))
        ->toMatch('/^upload-[A-Za-z0-9]{4}\.svg$/');
});

test('uploads through a Filament form are stored under these names', function () {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    ServingFilament::dispatch();
    Storage::fake('public');
    $this->actingAs(filamentUser(['page_seos.edit']));

    Livewire::test(ManagePageSeos::class)
        ->callAction(CreateAction::class, ['route_name' => 'faqs', 'og_image' => UploadedFile::fake()->image('FAQ Share.png')])
        ->assertHasNoFormErrors();

    $path = PageSeo::sole()->og_image;
    expect($path)->toMatch('#^seo/faq-share-[A-Za-z0-9]{4}\.png$#');
    Storage::disk('public')->assertExists($path);
});
