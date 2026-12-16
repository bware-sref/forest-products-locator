<?php

use App\Enums\MillAttention;
use App\Jobs\GeocodeMill;
use App\Models\Mill;
use App\Models\MillEdit;
use App\Models\MillType;
use App\Models\State;
use Illuminate\Support\Facades\Bus;

beforeEach(function () {
    // approve() queues a geocode, and the test queue is sync: never reach the real geocoding service
    Bus::fake([GeocodeMill::class]);
    $this->state = State::factory()->create();
    $this->mill = Mill::factory()->for($this->state)->create();
});

test('each submission gets its own review, approve and reject hashes', function () {
    [$a, $b] = MillEdit::factory()->for($this->mill)->count(2)->create();

    $hashes = [$a->review_hash, $a->approve_hash, $a->reject_hash, $b->review_hash, $b->approve_hash, $b->reject_hash];
    expect(array_unique($hashes))->toHaveCount(6)
        ->and(array_filter($hashes))->toHaveCount(6);
});

test('didAddressChange() spots changes to the physical address or state', function (array $changes, bool $changed) {
    $edit = MillEdit::factory()->for($this->mill)->withChanges($changes)->create();

    expect($edit->didAddressChange())->toBe($changed);
})->with([
    'street' => [['physical_address' => '9 New St'], true],
    'city' => [['physical_city' => 'Macon'], true],
    'zip' => [['physical_zip' => '31201'], true],
    'state' => [['state_id' => 999], true],
    'name only' => [['mill_name' => 'New Name'], false],
    'phone only' => [['telephone' => '706-555-0199'], false],
]);

test('the review page sees mill types by name, and the mill\'s other values where unchanged', function () {
    $sawmill = MillType::factory()->create();
    $edit = MillEdit::factory()->for($this->mill)->withChanges(['mill_types' => [$sawmill->id]])->create();

    $submitted = $edit->prepareSubmitted();

    expect($submitted['mill_types'])->toBe([$sawmill->name])
        ->and($submitted['mill_name'])->toBe($this->mill->mill_name)
        ->and($submitted['state'])->toBe($this->state->name);
});

test('a new business has no original mill to compare against', function () {
    $edit = MillEdit::factory()->newBusiness(['state_id' => $this->state->id])->create();

    expect($edit->isNewMill())->toBeTrue()
        ->and($edit->originalMill())->toBe([]);
});

describe('isNewMill()', function () {
    test('an edit to an existing mill is not new', function () {
        $edit = MillEdit::factory()->for(Mill::factory()->for($this->state))->create();

        expect($edit->isNewMill())->toBeFalse();
    });

    test('a new business is still new after approval sets its mill', function () {
        $edit = MillEdit::factory()->newBusiness(['state_id' => $this->state->id])->create();

        $edit->approve();

        expect($edit->fresh())
            ->mill_id->not->toBeNull()
            ->isNewMill()->toBeTrue();
    });

    test('an old edit with no changes (from before those were blocked) is not new', function () {
        $mill = Mill::factory()->for($this->state)->create();
        $edit = MillEdit::factory()->for($mill)->create([
            'proposed_changes' => ['diff' => [], 'changes' => ['mill_types' => [], 'wood_species' => []]],
        ]);

        expect($edit->isNewMill())->toBeFalse();
    });

    test('an edit stored in the older format without a diff key is not new', function () {
        $mill = Mill::factory()->for($this->state)->create();
        $edit = MillEdit::factory()->for($mill)->create([
            'proposed_changes' => ['mill_name' => ['from' => 'Old', 'to' => 'New']],
        ]);

        expect($edit->isNewMill())->toBeFalse();
    });
});

describe('geocoding after approval', function () {
    test('an approved address change drops the old pin and queues a lookup for the new address', function () {
        expect($this->mill->hasLatLng())->toBeTrue();
        $edit = MillEdit::factory()->for($this->mill)->withChanges(['physical_address' => '9 Elm Street'])->create();

        $edit->approve();

        expect($this->mill->fresh())
            ->physical_address->toBe('9 Elm Street')
            ->latitude->toBeNull()
            ->longitude->toBeNull()
            ->needs_geocode->toBeTrue();
        Bus::assertDispatchedTimes(GeocodeMill::class, 1);
        Bus::assertDispatched(GeocodeMill::class, fn (GeocodeMill $job) => $job->mill->is($this->mill) && ! $job->allowFailures);
    });

    test('until the lookup succeeds, the mill needs attention as not on the map', function () {
        MillEdit::factory()->for($this->mill)->withChanges(['physical_city' => 'Elsewhere'])->create()->approve();

        expect(Mill::needsAttention(MillAttention::NoLocation)->pluck('id')->all())->toBe([$this->mill->id]);
    });

    test('an approved change that leaves the address alone keeps the pin and queues nothing', function () {
        $before = $this->mill->only(['latitude', 'longitude']);
        MillEdit::factory()->for($this->mill)->withChanges(['email' => 'new@example.com'])->create()->approve();

        expect($this->mill->fresh()->only(['latitude', 'longitude']))->toEqual($before);
        Bus::assertNotDispatched(GeocodeMill::class);
    });

    test('an approved new business is queued for a lookup', function () {
        $edit = MillEdit::factory()->newBusiness(['state_id' => $this->state->id])->create();

        $edit->approve();

        $mill = Mill::find($edit->fresh()->mill_id);
        expect($mill)->latitude->toBeNull()->needs_geocode->toBeTrue();
        Bus::assertDispatched(GeocodeMill::class, fn (GeocodeMill $job) => $job->mill->is($mill));
    });
});
