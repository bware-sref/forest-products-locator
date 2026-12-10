<?php

use App\Enums\PublicationStatus;
use App\Models\Mill;

// a mill already holding $matchId; Pending, since taken URLs count whatever the mill's status
function millWithMatchId(string $matchId): Mill
{
    return makePendingMill(['match_id' => $matchId, 'status' => PublicationStatus::Pending]);
}

test('a free name is the URL as it is', function () {
    expect(Mill::makeMatchId(['mill_name' => 'Acme', 'physical_city' => 'Mobile']))->toBe('acme');
});

test('a longer URL that starts with the same words doesn\'t take the name', function () {
    millWithMatchId('acme-lumber-co');

    expect(Mill::makeMatchId(['mill_name' => 'Acme', 'physical_city' => 'Mobile']))->toBe('acme');
});

test('a taken name adds the city', function () {
    millWithMatchId('acme');

    expect(Mill::makeMatchId(['mill_name' => 'Acme', 'physical_city' => 'Mobile']))->toBe('acme-mobile');
});

test('a taken name and city is numbered', function () {
    millWithMatchId('acme');
    millWithMatchId('acme-mobile');

    expect(Mill::makeMatchId(['mill_name' => 'Acme', 'physical_city' => 'Mobile']))->toBe('acme-mobile-1');
});

test('numbering continues from the highest number, compared as numbers', function () {
    collect(['acme', 'acme-mobile', 'acme-mobile-2', 'acme-mobile-9', 'acme-mobile-10', 'acme-mobile-lumber'])
        ->each(fn (string $matchId) => millWithMatchId($matchId));

    expect(Mill::makeMatchId(['mill_name' => 'Acme', 'physical_city' => 'Mobile']))->toBe('acme-mobile-11');
});

test('without a city, a taken name is numbered', function () {
    millWithMatchId('acme');

    expect(Mill::makeMatchId(['mill_name' => 'Acme']))->toBe('acme-1');
});

test('a new mill gets its URL when created', function () {
    millWithMatchId('acme');

    expect(makePendingMill(['mill_name' => 'Acme', 'physical_city' => 'Mobile'])->match_id)->toBe('acme-mobile');
});
