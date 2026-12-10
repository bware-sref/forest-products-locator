<?php

use App\Filament\Resources\Faqs\FaqResource;
use App\Filament\Resources\Faqs\Pages\CreateFaq;
use App\Filament\Resources\Faqs\Pages\EditFaq;
use App\Filament\Resources\Faqs\Pages\ListFaqs;
use App\Models\Faq;
use Filament\Facades\Filament;
use Livewire\Livewire;

/**
 * Filament trial panel (/filament, branch spike/filament).
 * Plain actingAs() works here: the panel runs on the `web` guard, where the Spatie permissions live.
 */
beforeEach(function () {
    Filament::setCurrentPanel('filament');
});

it('keeps users with no role or permission out of the panel', function () {
    $this->actingAs(filamentUser())
        ->get('/filament')
        ->assertForbidden();
});

it('hides FAQs from a panel user without faqs permissions', function () {
    $this->actingAs(filamentUser(['mills.see']))
        ->get('/filament/faqs')
        ->assertForbidden();
});

it('lets faqs.see list and view but not create or edit', function () {
    $faq = Faq::factory()->create();

    $this->actingAs(filamentUser(['faqs.see']));

    $this->get('/filament/faqs')->assertOk()->assertSee($faq->question);
    $this->get("/filament/faqs/{$faq->id}")->assertOk();
    $this->get('/filament/faqs/create')->assertForbidden();
    $this->get("/filament/faqs/{$faq->id}/edit")->assertForbidden();
});

it('creates an FAQ with faqs.edit, letting the model fill slug and published_at', function () {
    $this->actingAs(filamentUser(['faqs.edit']));

    Livewire::test(CreateFaq::class)
        ->fillForm([
            'question' => 'How are mills listed?',
            'answer' => '<p>From state data.</p>',
            'order' => 3,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $faq = Faq::where('question', 'How are mills listed?')->sole();
    expect($faq->slug)->toBe('how-are-mills-listed')
        ->and($faq->published_at)->not->toBeNull()
        ->and($faq->order)->toBe(3);
});

it('requires question and answer', function () {
    $this->actingAs(filamentUser(['faqs.edit']));

    Livewire::test(CreateFaq::class)
        ->fillForm(['question' => '', 'answer' => ''])
        ->call('create')
        ->assertHasFormErrors(['question' => 'required', 'answer']);
});

it('shows Unpublish At only once Publish At is set', function () {
    $this->actingAs(filamentUser(['faqs.edit']));

    Livewire::test(CreateFaq::class)
        ->assertFormFieldHidden('unpublished_at')
        ->fillForm(['published_at' => now()->toDateTimeString()])
        ->assertFormFieldVisible('unpublished_at');
});

it('edits an FAQ', function () {
    $faq = Faq::factory()->create(['question' => 'Old question']);
    $this->actingAs(filamentUser(['faqs.edit']));

    Livewire::test(EditFaq::class, ['record' => $faq->getRouteKey()])
        ->fillForm(['question' => 'New question'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($faq->fresh()->question)->toBe('New question')
        ->and($faq->fresh()->slug)->toBe('new-question');
});

it('lists and edits scheduled and expired FAQs that the public scope hides', function () {
    $scheduled = Faq::factory()->create(['published_at' => now()->addWeek(), 'unpublished_at' => null]);
    $expired = Faq::factory()->create(['published_at' => now()->subMonth(), 'unpublished_at' => now()->subDay()]);

    expect(Faq::whereKey([$scheduled->id, $expired->id])->count())->toBe(0); // public scope still applies elsewhere

    $this->actingAs(filamentUser(['faqs.edit']));

    Livewire::test(ListFaqs::class)->assertCanSeeTableRecords([$scheduled, $expired]);
    $this->get("/filament/faqs/{$scheduled->id}/edit")->assertOk();
    $this->get("/filament/faqs/{$expired->id}/edit")->assertOk();
});

it('filters FAQs by publication status', function () {
    $live = Faq::factory()->create(['published_at' => now()->subDay(), 'unpublished_at' => null]);
    $scheduled = Faq::factory()->create(['published_at' => now()->addWeek(), 'unpublished_at' => null]);
    $expired = Faq::factory()->create(['published_at' => now()->subMonth(), 'unpublished_at' => now()->subDay()]);

    $this->actingAs(filamentUser(['faqs.see']));

    Livewire::test(ListFaqs::class)
        ->filterTable('status', 'scheduled')
        ->assertCanSeeTableRecords([$scheduled])
        ->assertCanNotSeeTableRecords([$live, $expired])
        ->filterTable('status', 'published')
        ->assertCanSeeTableRecords([$live])
        ->assertCanNotSeeTableRecords([$scheduled, $expired])
        ->filterTable('status', 'expired')
        ->assertCanSeeTableRecords([$expired])
        ->assertCanNotSeeTableRecords([$live, $scheduled]);
});

/**
 * Delete, bulk delete and reorder authorize through Resource::getAuthorizationResponse(), not the can*() methods,
 * so these guard UsesTablePermissions against a faqs.see user changing anything.
 */
describe('faqs.see is read-only', function () {
    beforeEach(function () {
        $this->faq = Faq::factory()->create(['published_at' => now()->subDay(), 'unpublished_at' => null]);
        $this->actingAs(filamentUser(['faqs.see']));
    });

    it('can\'t bulk delete', function () {
        // before UsesTablePermissions overrode getAuthorizationResponse(), this action ran and deleted the FAQ
        Livewire::test(ListFaqs::class)->assertTableBulkActionHidden('delete');
    });

    it('can\'t delete, bulk delete or reorder, by the resource\'s own checks', function () {
        expect(FaqResource::canDelete($this->faq))->toBeFalse()
            ->and(FaqResource::canDeleteAny())->toBeFalse()
            ->and(FaqResource::canReorder())->toBeFalse()
            ->and(FaqResource::canViewAny())->toBeTrue()
            ->and(FaqResource::canView($this->faq))->toBeTrue();
    });
});
