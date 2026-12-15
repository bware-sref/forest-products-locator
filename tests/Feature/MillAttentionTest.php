<?php

use App\Enums\ImportStatus;
use App\Enums\MillAttention;
use App\Enums\PublicationStatus;
use App\Enums\UserRoles;
use App\Filament\Resources\Mills\Pages\ListMills;
use App\Filament\Widgets\MillsNeedingAttention;
use App\Jobs\GeocodeMill;
use App\Models\County;
use App\Models\Mill;
use App\Statistics\MillStats;
use App\Statistics\StatsLinks;
use Filament\Events\ServingFilament;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Bus;
use Livewire\Livewire;

/**
 * Mills needing attention (MillAttention): the shared conditions, the Mill::needsAttention() scope, the Mills table
 * filter, the dashboard widget and the By State statistics section.
 */
beforeEach(function () {
    Filament::setCurrentPanel('admin');
    ServingFilament::dispatch();
    Bus::fake([GeocodeMill::class]);

    $this->georgia = namedState('Georgia', 'GA');
    $this->alabama = namedState('Alabama', 'AL');
    $this->clarke = County::factory()->create(['state_id' => $this->georgia->id, 'name' => 'Clarke']);
    $this->lee = County::factory()->create(['state_id' => $this->alabama->id, 'name' => 'Lee']);
});

/**
 * An approved mill with nothing wrong, in Georgia (Clarke County) unless the attributes say otherwise.
 */
function healthyMill(array $attributes = []): Mill
{
    $mill = Mill::factory()->create(['state_id' => test()->georgia->id, 'county_id' => test()->clarke->id, ...$attributes]);

    return $mill->refresh();
}

/**
 * One Georgia mill per reason, plus mills that look close but are fine.
 *
 * @return array<string, Mill>
 */
function attentionMills(): array
{
    $running = makeImport(test()->georgia->id, ['status' => ImportStatus::Processing]);
    $failed = makeImport(test()->georgia->id, ['status' => ImportStatus::Failed]);

    $stale = healthyMill(['mill_name' => 'Stale Pin Lumber']);
    $stale->update(['needs_geocode' => true]);

    return [
        'healthy' => healthyMill(['mill_name' => 'Healthy Lumber']),
        MillAttention::NoLocation->value => healthyMill(['mill_name' => 'No Pin Lumber', 'latitude' => null, 'longitude' => null]),
        MillAttention::StaleLocation->value => $stale,
        MillAttention::Invalid->value => healthyMill(['mill_name' => 'Invalid Lumber', 'status' => PublicationStatus::Invalid]),
        'error' => healthyMill(['mill_name' => 'Error Lumber', 'status' => PublicationStatus::Error]),
        MillAttention::NoCounty->value => healthyMill(['mill_name' => 'No County Lumber', 'county_id' => null]),
        MillAttention::StuckPending->value => healthyMill(['mill_name' => 'Failed Import Lumber', 'status' => PublicationStatus::Pending, 'import_id' => $failed->id]),
        'pending by hand' => healthyMill(['mill_name' => 'Hand Pending Lumber', 'status' => PublicationStatus::Pending]),
        'importing' => healthyMill(['mill_name' => 'Importing Lumber', 'status' => PublicationStatus::Pending, 'import_id' => $running->id]),
        'rejected' => healthyMill(['mill_name' => 'Rejected Lumber', 'status' => PublicationStatus::Rejected, 'latitude' => null, 'longitude' => null]),
    ];
}

function attentionNames(?MillAttention $reason = null): array
{
    return Mill::needsAttention($reason)->orderBy('mill_name')->pluck('mill_name')->all();
}

describe('the scope', function () {
    test('each reason finds only its own mills', function (MillAttention $reason, array $expected) {
        attentionMills();

        expect(attentionNames($reason))->toBe($expected);
    })->with([
        'not on the map' => [MillAttention::NoLocation, ['No Pin Lumber']],
        'map pin may be wrong' => [MillAttention::StaleLocation, ['Stale Pin Lumber']],
        'invalid, error included' => [MillAttention::Invalid, ['Error Lumber', 'Invalid Lumber']],
        'no county' => [MillAttention::NoCounty, ['No County Lumber']],
        'pending outside a running import' => [MillAttention::StuckPending, ['Failed Import Lumber', 'Hand Pending Lumber']],
    ]);

    test('without a reason it finds every problem, and nothing healthy, rejected or still importing', function () {
        attentionMills();

        expect(attentionNames())->toBe([
            'Error Lumber', 'Failed Import Lumber', 'Hand Pending Lumber', 'Invalid Lumber', 'No County Lumber', 'No Pin Lumber', 'Stale Pin Lumber',
        ]);
    });

    test('a mill with two problems is listed once, and counted under both', function () {
        healthyMill(['mill_name' => 'Lost Lumber', 'latitude' => null, 'longitude' => null, 'county_id' => null]);

        expect(attentionNames())->toBe(['Lost Lumber'])
            ->and(MillAttention::counts(Mill::needsAttention()))->toMatchArray([
                MillAttention::NoLocation->value => 1,
                MillAttention::NoCounty->value => 1,
                MillAttention::StaleLocation->value => 0,
            ]);
    });

    test('a zero coordinate counts as no location, like hasLatLng()', function () {
        healthyMill(['mill_name' => 'Null Island Lumber', 'latitude' => 0, 'longitude' => 0]);

        expect(attentionNames(MillAttention::NoLocation))->toBe(['Null Island Lumber'])
            ->and(attentionNames(MillAttention::StaleLocation))->toBe([]);
    });

    test('an address change without new coordinates needs a new pin until geocoding succeeds', function () {
        $mill = healthyMill(['mill_name' => 'Moved Lumber']);
        $mill->update(['physical_address' => '1 New Road']);

        expect(attentionNames(MillAttention::StaleLocation))->toBe(['Moved Lumber']);

        $mill->applyGeocodeResults(['latitude' => 33.95, 'longitude' => -83.38]);

        expect(attentionNames())->toBe([]);
    });

    test('a pending mill is stuck once its import completes, too', function () {
        $import = makeImport($this->georgia->id, ['status' => ImportStatus::Processing]);
        healthyMill(['mill_name' => 'Unpublished Lumber', 'status' => PublicationStatus::Pending, 'import_id' => $import->id]);

        expect(attentionNames(MillAttention::StuckPending))->toBe([]);

        $import->update(['status' => ImportStatus::Completed]);

        expect(attentionNames(MillAttention::StuckPending))->toBe(['Unpublished Lumber']);
    });
});

describe('counts', function () {
    test('every reason is counted, zeros included', function () {
        attentionMills();

        expect(MillAttention::counts(Mill::needsAttention()))->toBe([
            'no_location' => 1,
            'stale_location' => 1,
            'invalid' => 2,
            'no_county' => 1,
            'stuck_pending' => 2,
        ]);
    });

    test('the By State statistics count one state, hidden mills included', function () {
        attentionMills();
        healthyMill(['state_id' => $this->alabama->id, 'county_id' => null]);

        expect(MillStats::for($this->georgia)->needsAttention())->toBe(MillAttention::counts(Mill::needsAttention()->where('state_id', $this->georgia->id)))
            ->and(MillStats::for($this->alabama)->needsAttention())->toMatchArray(['no_county' => 1, 'invalid' => 0])
            ->and(MillStats::for(null)->needsAttention()['no_county'])->toBe(2);
    });
});

describe('the Mills table filter', function () {
    test('filters the list to one reason', function () {
        $mills = attentionMills();
        $this->actingAs(filamentUser(['mills.see']));

        Livewire::test(ListMills::class)
            ->filterTable('attention', MillAttention::StuckPending->value)
            ->assertCanSeeTableRecords([$mills['stuck_pending'], $mills['pending by hand']])
            ->assertCanNotSeeTableRecords([$mills['healthy'], $mills['importing'], $mills['no_county']]);
    });

    test('the statistics link opens the list already filtered', function () {
        $mills = attentionMills();
        $this->actingAs(filamentUser(['mills.see']));

        $url = (new StatsLinks)->millsNeedingAttention(MillAttention::NoCounty, $this->georgia);
        parse_str(parse_url($url, PHP_URL_QUERY), $query);

        expect($query['filters'])->toBe(['attention' => ['value' => 'no_county'], 'state_id' => ['value' => (string) $this->georgia->id]]);

        Livewire::withQueryParams($query)
            ->test(ListMills::class)
            ->assertCanSeeTableRecords([$mills['no_county']])
            ->assertCanNotSeeTableRecords([$mills['healthy'], $mills['no_location']]);
    });

    test('an unknown reason in the URL is ignored, not an error', function () {
        $mills = attentionMills();
        $this->actingAs(filamentUser(['mills.see']));

        Livewire::withQueryParams(['filters' => ['attention' => ['value' => 'bogus']]])
            ->test(ListMills::class)
            ->assertOk()
            ->assertCanSeeTableRecords([$mills['healthy'], $mills['no_county']]);
    });
});

describe('the dashboard widget', function () {
    test('counts every state for Superadmins and Administrators', function (UserRoles $role) {
        attentionMills();
        healthyMill(['state_id' => $this->alabama->id, 'county_id' => null]);
        $this->actingAs(filamentUser(['mills.see'], $role));

        Livewire::test(MillsNeedingAttention::class)
            ->assertSeeInOrder(['No county', '2', 'Published, but missing from searches by county.'])
            ->assertSee('Problems with mills that an admin can fix.');
    })->with([UserRoles::SUPER, UserRoles::ADMIN]);

    test('a State Agent counts their own state only', function () {
        attentionMills();
        healthyMill(['state_id' => $this->alabama->id, 'mill_name' => 'Alabama Lumber', 'latitude' => null, 'longitude' => null]);
        $this->actingAs(filamentStateAgent($this->alabama->id, ['mills.see']));

        $stats = (fn () => $this->getStats())->call(new MillsNeedingAttention);

        expect(collect($stats)->mapWithKeys(fn ($stat) => [$stat->getLabel() => $stat->getValue()])->all())->toBe([
            'Not on the map' => '1',
            'Map pin may be wrong' => '0',
            'Invalid' => '0',
            'No county' => '0',
            'Stuck in Pending' => '0',
        ]);
    });

    test('links and highlights each problem, and neither when there are none', function () {
        healthyMill(['county_id' => null]);
        $this->actingAs(filamentUser(['mills.see'], UserRoles::ADMIN));

        $stats = collect((fn () => $this->getStats())->call(new MillsNeedingAttention))->keyBy(fn ($stat) => $stat->getLabel());

        expect($stats['No county']->getUrl())->toBe((new StatsLinks)->millsNeedingAttention(MillAttention::NoCounty))
            ->and($stats['Invalid']->getUrl())->toBeNull()
            // the CSS hook that colors the warning icon
            ->and($stats['No county']->getExtraAttributes())->toBe(['class' => 'fpn-attention-alert'])
            ->and($stats['Invalid']->getExtraAttributes())->toBe([]);
    });

    test('needs the Mills list', function () {
        $this->actingAs(filamentUser(['faqs.see'], UserRoles::EDITOR));
        expect(MillsNeedingAttention::canView())->toBeFalse();

        $this->actingAs(filamentUser(['mills.see'], UserRoles::EDITOR));
        expect(MillsNeedingAttention::canView())->toBeTrue();
    });

    test('shows on the dashboard', function () {
        $this->actingAs(filamentUser(['mills.see'], UserRoles::ADMIN))
            ->get('/admin')
            ->assertOk()
            ->assertSeeLivewire(MillsNeedingAttention::class);
    });
});

describe('the By State statistics section', function () {
    test('lists every reason, linking the ones with mills for users who can see the list', function () {
        attentionMills();

        $this->actingAs(filamentUser(['statistics.see', 'mills.see']))
            ->get('/admin/statistics/state?state=GA')
            ->assertOk()
            ->assertSee('Stuck in Pending')
            ->assertSee(e((new StatsLinks)->millsNeedingAttention(MillAttention::StuckPending, $this->georgia)), false)
            ->assertDontSee('Flagged for review');
    });

    test('shows the counts without links to users who can\'t see the list', function () {
        attentionMills();

        $this->actingAs(filamentUser(['statistics.see']))
            ->get('/admin/statistics/state?state=GA')
            ->assertOk()
            ->assertSee('Stuck in Pending')
            ->assertDontSee(e((new StatsLinks)->millsNeedingAttention(MillAttention::StuckPending, $this->georgia)), false);
    });
});
