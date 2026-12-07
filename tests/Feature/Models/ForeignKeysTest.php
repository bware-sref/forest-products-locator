<?php

use App\Models\County;
use App\Models\Mill;
use App\Models\State;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Deleting a state or county must never take mills with it. These used to cascade: deleting a county deleted every
 * mill in it, and deleting a state deleted its mills and every mill mailed from it (only counties.state_id, by
 * accident, stopped that). Now the database refuses, and a deleted mailing state just clears the mailing address.
 */
beforeEach(function () {
    $this->georgia = State::factory()->create(['name' => 'Georgia', 'abbreviation' => 'GA']);
});

/**
 * Rows deleted straight through the query builder, so no model event or activity log entry stands in the way:
 * this tests the database's rules, not the app's.
 */
function deleteRow(string $table, int $id): void
{
    DB::table($table)->where('id', $id)->delete();
}

test('a county with mills can\'t be deleted, and its mills stay', function () {
    $county = County::factory()->create(['state_id' => $this->georgia->id, 'name' => 'Clarke']);
    $mill = Mill::factory()->for($this->georgia)->create(['county_id' => $county->id]);

    expect(fn () => deleteRow('counties', $county->id))->toThrow(QueryException::class);

    expect(County::find($county->id))->not->toBeNull()
        ->and(Mill::withoutGlobalScopes()->find($mill->id))->not->toBeNull();
});

test('a county with no mills can be deleted', function () {
    $county = County::factory()->create(['state_id' => $this->georgia->id, 'name' => 'Oconee']);

    deleteRow('counties', $county->id);

    expect(County::find($county->id))->toBeNull();
});

test('a state with mills can\'t be deleted, and its mills stay', function () {
    $mill = Mill::factory()->for($this->georgia)->create(['county_id' => null]);

    expect(fn () => deleteRow('states', $this->georgia->id))->toThrow(QueryException::class);

    expect(Mill::withoutGlobalScopes()->find($mill->id))->not->toBeNull();
});

test('a state with counties can\'t be deleted, even with no mills', function () {
    County::factory()->create(['state_id' => $this->georgia->id, 'name' => 'Clarke']);

    expect(fn () => deleteRow('states', $this->georgia->id))->toThrow(QueryException::class);

    expect(State::find($this->georgia->id))->not->toBeNull();
});

test('deleting a mill\'s mailing state clears its mailing state instead of deleting the mill', function () {
    $alabama = State::factory()->create(['name' => 'Alabama', 'abbreviation' => 'AL']);
    $mill = Mill::factory()->for($alabama)->create(['county_id' => null, 'mailing_state_id' => $this->georgia->id]);

    deleteRow('states', $this->georgia->id);

    expect(State::find($this->georgia->id))->toBeNull()
        ->and(Mill::withoutGlobalScopes()->find($mill->id))->not->toBeNull()
        ->and(Mill::withoutGlobalScopes()->find($mill->id)->mailing_state_id)->toBeNull();
});
