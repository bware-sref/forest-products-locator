<?php

use App\Enums\PublicationStatus;
use App\Jobs\ProcessMill;
use App\Jobs\SendMillEditApprovalNotice;
use App\Jobs\SendMillEditRejectionNotice;
use App\Models\Mill;
use App\Models\MillEdit;
use App\Models\MillType;
use App\Models\State;
use App\Models\WoodSpecies;
use Illuminate\Support\Facades\Bus;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * The review links in notification emails: /mill-edits/{review_hash}, plus approve/reject POSTs keyed by their own
 * hashes. Anyone holding a link can act on it; there's no login. Once reviewed, the review link shows the result to
 * whoever just reviewed it and to logged-in admins, and is a 404 for anyone else.
 */
beforeEach(function () {
    Bus::fake([ProcessMill::class, SendMillEditApprovalNotice::class, SendMillEditRejectionNotice::class]);

    $this->state = State::factory()->create();
    $this->mill = Mill::factory()->for($this->state)->create([
        'mill_name' => 'Old Name Lumber',
        'physical_address' => '1 Old Rd',
    ]);
});

describe('review page', function () {
    test('an edit shows the original and the proposed changes', function () {
        $edit = MillEdit::factory()->for($this->mill)->withChanges(['mill_name' => 'New Name Lumber'])->create();

        $this->get("/mill-edits/{$edit->review_hash}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('mill-edit-show')
                ->where('original.mill_name', 'Old Name Lumber')
                ->where('submitted.mill_name', 'New Name Lumber')
                ->where('millEdit.id', $edit->id),
            );
    });

    test('a new business submission shows the submitted details', function () {
        $edit = MillEdit::factory()->newBusiness(['mill_name' => 'Brand New Mill', 'state_id' => $this->state->id])->create();

        $this->get("/mill-edits/{$edit->review_hash}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('review-new-mill')
                ->where('submitted.mill_name', 'Brand New Mill')
                ->where('submitted.state', $this->state->name),
            );
    });

    test('an edit that was already reviewed 404s for someone not logged in', function (string $status) {
        $edit = MillEdit::factory()->for($this->mill)->{$status}()->create();

        $this->get("/mill-edits/{$edit->review_hash}")->assertNotFound();
    })->with(['approved', 'rejected']);

    test('a logged-in admin sees that it was already reviewed, with the reason and where to go next', function () {
        $edit = MillEdit::factory()->for($this->mill)->rejected()->create(['rejection_reason' => 'Closed in 2019.', 'reviewed_at' => now()]);

        $this->actingAs(filamentUser(['mills.see']))
            ->get("/mill-edits/{$edit->review_hash}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('review-result')
                ->where('status', 'rejected')
                ->where('reviewedNow', false)
                ->where('rejectionReason', 'Closed in 2019.')
                ->where('millName', 'Old Name Lumber')
                ->where('millUrl', route('mills.show', $this->mill))
                ->where('dashboardUrl', url('/filament')),
            );
    });

    test('a Backpack login counts too', function () {
        $edit = MillEdit::factory()->for($this->mill)->approved()->create();
        backpack_auth()->setUser(filamentUser(['mills.see']));

        $this->get("/mill-edits/{$edit->review_hash}")->assertOk();
    });

    test('a user with no admin access doesn\'t', function () {
        $edit = MillEdit::factory()->for($this->mill)->approved()->create();

        $this->actingAs(filamentUser())->get("/mill-edits/{$edit->review_hash}")->assertNotFound();
    });

    test('the approve and reject hashes don\'t open the review page', function () {
        $edit = MillEdit::factory()->for($this->mill)->create();

        $this->get("/mill-edits/{$edit->approve_hash}")->assertNotFound();
        $this->get("/mill-edits/{$edit->reject_hash}")->assertNotFound();
    });
});

describe('approving', function () {
    test('an edit is applied to the mill', function () {
        $sawmill = MillType::factory()->create();
        $pine = WoodSpecies::factory()->create();
        $edit = MillEdit::factory()->for($this->mill)->withChanges([
            'mill_name' => 'New Name Lumber',
            'mill_types' => [$sawmill->id],
            'wood_species' => [$pine->id],
        ])->create();

        $this->post("/mill-edits/{$edit->approve_hash}/approve")
            ->assertRedirect(route('mill-edits.show', $edit));

        $mill = $this->mill->fresh();
        expect($mill->mill_name)->toBe('New Name Lumber')
            ->and($mill->millTypes->pluck('id')->all())->toBe([$sawmill->id])
            ->and($mill->woodSpecies->pluck('id')->all())->toBe([$pine->id])
            ->and($edit->fresh())
            ->status->toBe(PublicationStatus::Approved)
            ->reviewed_at->not->toBeNull();
    });

    test('approving runs the processing chain for the mill', function () {
        $edit = MillEdit::factory()->for($this->mill)->create();

        $this->post("/mill-edits/{$edit->approve_hash}/approve");

        Bus::assertDispatched(ProcessMill::class, fn (ProcessMill $job) => $job->mill->is($this->mill));
    });

    test('an approved address change flags the mill for geocoding', function () {
        $edit = MillEdit::factory()->for($this->mill)->withChanges(['physical_address' => '9 New St'])->create();

        $this->post("/mill-edits/{$edit->approve_hash}/approve");

        expect(freshMill($this->mill))
            ->physical_address->toBe('9 New St')
            ->needs_geocode->toBeTrue();
    });

    test('an approved edit that leaves the address alone doesn\'t flag the mill', function () {
        $edit = MillEdit::factory()->for($this->mill)->withChanges(['telephone' => '706-555-0199'])->create();

        $this->post("/mill-edits/{$edit->approve_hash}/approve");

        expect(freshMill($this->mill)->needs_geocode)->toBeFalse();
    });

    test('a new business becomes a published mill', function () {
        $sawmill = MillType::factory()->create();
        $edit = MillEdit::factory()->newBusiness([
            'mill_name' => 'Brand New Mill',
            'state_id' => $this->state->id,
            'mill_types' => [$sawmill->id],
        ])->create();

        $this->post("/mill-edits/{$edit->approve_hash}/approve")->assertRedirect();

        $mill = Mill::where('mill_name', 'Brand New Mill')->first(); // visible through ApprovedScope
        expect($mill)->not->toBeNull()
            ->and($mill->state_id)->toBe($this->state->id)
            ->and($mill->millTypes->pluck('id')->all())->toBe([$sawmill->id])
            ->and($edit->fresh()->mill_id)->toBe($mill->id);
        Bus::assertDispatched(ProcessMill::class, fn (ProcessMill $job) => $job->mill->is($mill));
    });

    test('the submitter is sent an approval notice', function () {
        $edit = MillEdit::factory()->for($this->mill)->create();

        $this->post("/mill-edits/{$edit->approve_hash}/approve");

        Bus::assertDispatched(SendMillEditApprovalNotice::class, fn ($job) => $job->millEdit->is($edit));
        Bus::assertNotDispatched(SendMillEditRejectionNotice::class);
    });

    test('afterwards, the reviewer sees what they did, logged in or not', function () {
        $edit = MillEdit::factory()->for($this->mill)->withChanges(['mill_name' => 'New Name Lumber'])->create();

        $this->followingRedirects()
            ->post("/mill-edits/{$edit->approve_hash}/approve")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('review-result')
                ->where('status', 'approved')
                ->where('reviewedNow', true)
                ->where('millName', 'New Name Lumber')
                ->where('dashboardUrl', null),
            );
    });

    test('an edit can only be approved once', function () {
        $edit = MillEdit::factory()->for($this->mill)->approved()->create();

        // back to the review link, which says it's already approved (to admins)
        $this->post("/mill-edits/{$edit->approve_hash}/approve")->assertRedirect(route('mill-edits.show', $edit));

        Bus::assertNotDispatched(ProcessMill::class);
        Bus::assertNotDispatched(SendMillEditApprovalNotice::class);
    });

    test('the review and reject hashes can\'t approve', function () {
        $edit = MillEdit::factory()->for($this->mill)->create();

        $this->post("/mill-edits/{$edit->review_hash}/approve")->assertNotFound();
        $this->post("/mill-edits/{$edit->reject_hash}/approve")->assertNotFound();

        expect($edit->fresh()->status)->toBe(PublicationStatus::Pending);
    });
});

describe('rejecting', function () {
    test('an edit is rejected and the mill left alone', function () {
        $edit = MillEdit::factory()->for($this->mill)->withChanges(['mill_name' => 'Rejected Name'])->create();

        $this->post("/mill-edits/{$edit->reject_hash}/reject")
            ->assertRedirect(route('mill-edits.show', $edit));

        expect($this->mill->fresh()->mill_name)->toBe('Old Name Lumber')
            ->and($edit->fresh())
            ->status->toBe(PublicationStatus::Rejected)
            ->reviewed_at->not->toBeNull();
        Bus::assertNotDispatched(ProcessMill::class);
    });

    test('a rejected new business creates no mill, and the reviewer is told so', function () {
        $edit = MillEdit::factory()->newBusiness(['mill_name' => 'Spam Mill', 'state_id' => $this->state->id])->create();

        $this->followingRedirects()
            ->post("/mill-edits/{$edit->reject_hash}/reject", ['rejection_reason' => 'Spam.'])
            ->assertInertia(fn (Assert $page) => $page
                ->component('review-result')
                ->where('status', 'rejected')
                ->where('reviewedNow', true)
                ->where('isNewMill', true)
                ->where('millName', 'Spam Mill')
                ->where('millUrl', null)
                ->where('rejectionReason', 'Spam.'),
            );

        expect(Mill::withoutGlobalScopes()->where('mill_name', 'Spam Mill')->exists())->toBeFalse();
    });

    test('the reviewer\'s reason is saved', function () {
        $edit = MillEdit::factory()->for($this->mill)->create();

        $this->post("/mill-edits/{$edit->reject_hash}/reject", ['rejection_reason' => 'This mill closed in 2019.']);

        expect($edit->fresh()->rejection_reason)->toBe('This mill closed in 2019.');
    });

    test('the reason is optional', function (?string $reason) {
        $edit = MillEdit::factory()->for($this->mill)->create();

        $this->post("/mill-edits/{$edit->reject_hash}/reject", ['rejection_reason' => $reason])->assertRedirect();

        expect($edit->fresh())
            ->status->toBe(PublicationStatus::Rejected)
            ->rejection_reason->toBeNull();
    })->with(['left out' => null, 'blank' => '']);

    test('the submitter is sent a rejection notice', function () {
        $edit = MillEdit::factory()->for($this->mill)->create();

        $this->post("/mill-edits/{$edit->reject_hash}/reject");

        Bus::assertDispatched(SendMillEditRejectionNotice::class, fn ($job) => $job->millEdit->is($edit));
        Bus::assertNotDispatched(SendMillEditApprovalNotice::class);
    });

    test('an edit can only be rejected once', function () {
        $edit = MillEdit::factory()->for($this->mill)->rejected()->create();

        $this->post("/mill-edits/{$edit->reject_hash}/reject")->assertRedirect(route('mill-edits.show', $edit));

        Bus::assertNotDispatched(SendMillEditRejectionNotice::class);
    });

    test('the approve hash can\'t reject', function () {
        $edit = MillEdit::factory()->for($this->mill)->create();

        $this->post("/mill-edits/{$edit->approve_hash}/reject")->assertNotFound();

        expect($edit->fresh()->status)->toBe(PublicationStatus::Pending);
    });
});
