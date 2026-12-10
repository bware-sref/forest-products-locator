<?php

use App\Models\Faq;

/**
 * Faq's PublishedDateScope hides scheduled and expired FAQs from the public site. The admin has to bypass it,
 * or those FAQs vanish from the list and their show/edit/update/delete routes 404.
 */
beforeEach(function () {
    $this->live = Faq::factory()->create(['question' => 'Live question', 'published_at' => now()->subDay(), 'unpublished_at' => null]);
    $this->scheduled = Faq::factory()->create(['question' => 'Scheduled question', 'published_at' => now()->addWeek(), 'unpublished_at' => null]);
    $this->expired = Faq::factory()->create(['question' => 'Expired question', 'published_at' => now()->subMonth(), 'unpublished_at' => now()->subDay()]);
});

it('still hides scheduled and expired FAQs outside the admin', function () {
    expect(Faq::pluck('id')->all())->toBe([$this->live->id]);
});

it('lists scheduled and expired FAQs in the admin', function () {
    loginAdminUser(['faqs.see']);

    $rows = json_encode(listRows($this, 'faq'));

    expect($rows)->toContain('Live question', 'Scheduled question', 'Expired question');
});

it('shows and edits scheduled and expired FAQs', function (string $which) {
    loginAdminUser(['faqs.edit']);
    $faq = $this->{$which};

    $this->get("/admin/faq/{$faq->id}/show")->assertOk();
    $this->get("/admin/faq/{$faq->id}/edit")->assertOk();
})->with(['scheduled', 'expired']);

it('updates a scheduled FAQ', function () {
    loginAdminUser(['faqs.edit']);

    $this->put("/admin/faq/{$this->scheduled->id}", [
        'id' => $this->scheduled->id,
        'question' => 'Rescheduled question',
        'answer' => $this->scheduled->answer,
        'order' => $this->scheduled->order,
        'published_at' => now()->addMonth()->format('Y-m-d H:i:s'),
    ])->assertRedirect();

    expect(Faq::withoutGlobalScopes()->find($this->scheduled->id)->question)->toBe('Rescheduled question');
});

it('deletes an expired FAQ', function () {
    loginAdminUser(['faqs.edit']);

    $this->delete("/admin/faq/{$this->expired->id}")->assertOk();

    expect(Faq::withoutGlobalScopes()->find($this->expired->id))->toBeNull();
});
