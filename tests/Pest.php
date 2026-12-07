<?php

use App\Enums\ImportStatus;
use App\Enums\PublicationStatus;
use App\Enums\UserRoles;
use App\Models\County;
use App\Models\Import;
use App\Models\Mill;
use App\Models\MillEdit;
use App\Models\MillType;
use App\Models\State;
use App\Models\StateAssistanceCategory;
use App\Models\StateAssistanceLink;
use App\Models\StateContact;
use App\Models\StateEconomicImpact;
use App\Models\StateForestOverview;
use App\Models\StateForestProduct;
use App\Models\StateForestryAgency;
use App\Models\StateForestType;
use App\Models\StatePage;
use App\Models\User;
use App\Models\WoodSpecies;
use App\Statistics\Snapshots;
use App\Support\ActivitySource;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind a different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->beforeEach(function () {
        /**
         * Basset (Backpack's asset loader) registers its own "basset" disk at boot with
         * 'url' => url('').'/storage', i.e. an absolute APP_URL. Pest's browser tests serve the app from
         * their own server (127.0.0.1:<random port>), so admin pages pointed the test browser at the dev
         * server instead: cross-origin, so Tabler's CSS/JS (tagged integrity + crossorigin="anonymous")
         * were blocked by CORS, and every other admin asset only loaded if the dev server was up.
         * A relative disk URL lets Basset emit same-origin paths that Pest's server serves from public/.
         */
        config(['filesystems.disks.basset.url' => '/storage']);
    })
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

function something()
{
    // ..
}

/**
 * Build a minimal GeoJSON FeatureCollection response body.
 * Shared by the ArcGIS service/exporter/config test suites.
 *
 * @param  array<int, array<string, mixed>>  $features
 */
function geojsonResponse(array $features): array
{
    return [
        'type' => 'FeatureCollection',
        'features' => $features,
    ];
}

/**
 * A feature matching the "georgia-mills" schema.
 */
function georgiaFeature(int $objectId = 1, string $millName = 'Test Mill'): array
{
    return [
        'type' => 'Feature',
        'geometry' => ['type' => 'Point', 'coordinates' => [-83.5, 33.1]],
        'properties' => [
            'OBJECTID' => $objectId,
            'MillName' => $millName,
            'ProductNote' => null,
            'Product1' => 'Sawmill - Hardwood',
            'Product2' => null,
            'Product3' => null,
            'Symbology' => 'Sawmill - Hardwood',
            'County' => 'Clarke',
            'AddressPhysical' => '123 Timber Rd',
            'City' => 'Athens',
            'State' => 'GA',
            'Zip' => '30601',
            'Telephone' => '706-555-0100',
            'CEO' => 'Jane Doe',
            'Mill_Type' => 'Sawmill',
            'Mill_Size' => 'B',
            'Species' => 'HW',
            'Latitude' => 33.1,
            'Longitude' => -83.5,
        ],
    ];
}

/**
 * A feature matching the "primary_processors" schema.
 */
function northCarolinaFeature(int $objectId = 1, string $company = 'Acme Lumber'): array
{
    return [
        'type' => 'Feature',
        'geometry' => ['type' => 'Point', 'coordinates' => [-84.3, 33.7]],
        'properties' => [
            'OBJECTID' => $objectId,
            'Company' => $company,
            'OP1' => 'Sawmill, Pine',
            'Lat' => 33.7,
            'Long' => -84.3,
        ],
    ];
}

/**
 * Mill import pipeline helpers (tests/Feature/Jobs).
 * Mill's and State's factories are empty, so these build the bare minimum by hand.
 */
function makeImport(?int $stateId = null, array $attributes = []): Import
{
    return Import::create([
        'state_id' => $stateId,
        'file_path' => 'imports/test.xlsx',
        'disk' => 'local',
        'model' => Mill::class,
        'status' => ImportStatus::Processing,
        ...$attributes,
    ]);
}

/**
 * A pending (i.e., freshly imported, unpublished) Mill.
 * Pending mills are hidden by Mill's global ApprovedScope; use freshMill() to reload one.
 */
function makePendingMill(array $attributes = []): Mill
{
    return Mill::create([
        'mill_name' => 'Test Mill '.Str::random(6),
        'status' => PublicationStatus::Pending,
        ...$attributes,
    ]);
}

/**
 * Reload a Mill regardless of its status.
 */
function freshMill(Mill $mill): ?Mill
{
    return Mill::withoutGlobalScopes()->find($mill->id);
}

/**
 * Admin panel helpers (tests/Feature/Admin).
 */
/**
 * Log in a user on the backpack guard with the given permissions (all 'web' guard, like the real ones).
 * Not actingAs(): it also makes backpack the default guard, so Spatie checks the 'web' permissions against the
 * wrong guard (see UploadFieldContrastTest).
 */
function loginAdminUser(array $permissions, ?UserRoles $role = null, ?int $stateId = null): User
{
    $user = User::factory()->create(['state_id' => $stateId]);

    foreach ($permissions as $permission) {
        $user->givePermissionTo(Permission::findOrCreate($permission, 'web'));
    }

    if ($role) {
        $user->assignRole(Role::findOrCreate($role->value, 'web'));
    }

    backpack_auth()->setUser($user);

    return $user;
}

function loginStateAgent(int $stateId, array $permissions): User
{
    return loginAdminUser($permissions, UserRoles::AGENT, $stateId);
}

/**
 * A user for the Filament trial panel, on the web guard (where the Spatie permissions live), so plain actingAs()
 * works: no backpack_auth() workaround. Not logged in: pass it to actingAs().
 */
function filamentUser(array $permissions = [], ?UserRoles $role = null, ?int $stateId = null): User
{
    $user = User::factory()->create(['state_id' => $stateId]);

    foreach ($permissions as $permission) {
        $user->givePermissionTo(Permission::findOrCreate($permission, 'web'));
    }

    if ($role) {
        $user->assignRole(Role::findOrCreate($role->value, 'web'));
    }

    return $user;
}

function filamentStateAgent(int $stateId, array $permissions): User
{
    return filamentUser($permissions, UserRoles::AGENT, $stateId);
}

/**
 * The rows Backpack's list view would show (its DataTables search endpoint).
 */
function listRows($test, string $segment): array
{
    return $test->postJson("/admin/{$segment}/search", [], ['X-Requested-With' => 'XMLHttpRequest'])
        ->assertOk()
        ->json();
}

function namedState(string $name, string $abbreviation): State
{
    return State::factory()->create(['name' => $name, 'abbreviation' => $abbreviation, 'slug' => Str::slug($name)]);
}

/**
 * A state with every section of its public page filled in.
 */
function fullyBuiltState(string $name = 'Georgia', string $abbreviation = 'GA'): State
{
    $state = namedState($name, $abbreviation);

    StatePage::factory()->for($state)->create(['hero_copy' => "<ul><li>{$state->name} grows trees.</li></ul>"]);
    StateContact::factory()->count(2)->for($state)->create();
    StateForestOverview::factory()->for($state)->create();
    StateForestType::factory()->count(2)->for($state)->create();
    StateForestProduct::factory()->count(3)->for($state)->create();
    StateEconomicImpact::factory()->for($state)->create();
    StateForestryAgency::factory()->for($state)->create();

    $category = StateAssistanceCategory::factory()->for($state)->create();
    StateAssistanceLink::factory()->count(2)->for($category, 'category')->create();

    return $state;
}

/**
 * axe severity for assertNoAccessibilityIssues(): 0 = critical only, 1 = critical + serious (the default), 3 = all.
 * Set A11Y_LEVEL inside the container to change it; see tests/Feature/Browser/A11yTest.php.
 */
function a11yLevel(): int
{
    return (int) (getenv('A11Y_LEVEL') ?: 1);
}

/**
 * Two states of mills with types, species, counties, submissions, logged changes and snapshots, plus a Superadmin
 * with every statistics permission: enough for every Statistics chart to draw. Returns that user, not logged in.
 */
function seedStatisticsForBrowser(): User
{
    $georgia = State::factory()->create(['name' => 'Georgia', 'abbreviation' => 'GA']);
    $alabama = State::factory()->create(['name' => 'Alabama', 'abbreviation' => 'AL']);

    // a few real Georgia counties (FIPS 13xxx), so the map has shapes to shade
    $counties = collect(['Fulton' => '121', 'Cobb' => '067', 'DeKalb' => '089', 'Gwinnett' => '135', 'Appling' => '001', 'Bibb' => '021'])
        ->map(fn ($fips, $name) => County::forceCreate(['name' => $name, 'state_id' => $georgia->id, 'state_code' => '13', 'fips_code' => $fips]))
        ->values();

    $types = collect(['Sawmill', 'Pallet', 'Pulp & Paper', 'Chip Mill', 'Pellet', 'Other'])->map(fn ($name) => MillType::factory()->create(['name' => $name]));
    $species = collect(['Pine', 'Oak', 'Poplar'])->map(fn ($name) => WoodSpecies::factory()->create(['name' => $name]));

    foreach ([$georgia, $alabama] as $state) {
        Mill::factory()->for($state)->count($state->is($georgia) ? 30 : 12)->create()->each(function (Mill $mill, int $i) use ($types, $species, $counties, $state) {
            $mill->millTypes()->attach($types->random(random_int(1, 2)));
            $mill->woodSpecies()->attach($species->random(random_int(1, 3)));
            DB::table('mills')->where('id', $mill->id)->update([
                'county_id' => $state->name === 'Georgia' ? $counties[$i % 4]->id : null,
                'size' => ['Small', 'Medium', 'Large', ''][$i % 4],
                'email' => $i % 3 ? $mill->email : null,
                'created_at' => now()->subMonths($i % 14),
                'updated_at' => now()->subDays($i * 17),
            ]);
        });
    }

    $mill = Mill::where('state_id', $georgia->id)->first();
    MillEdit::factory()->for($mill)->withChanges(['email' => 'new@example.com', 'web_site' => 'https://new.example'])->create(['created_at' => now()->subDays(12)]);
    MillEdit::factory()->newBusiness(['state_id' => $georgia->id])->create(['created_at' => now()->subDays(50)]);
    MillEdit::factory()->newBusiness(['state_id' => $alabama->id])->create(['status' => PublicationStatus::Approved, 'created_at' => now()->subDays(40), 'reviewed_at' => now()->subDays(37)]);

    $user = User::factory()->create(['name' => 'Stats Tester']);
    foreach (['statistics.see', 'statistics.compare_states', 'mills.edit', 'activity_log.see'] as $permission) {
        $user->givePermissionTo(Permission::findOrCreate($permission, 'web'));
    }
    $user->assignRole(Role::findOrCreate(UserRoles::SUPER->value, 'web'));

    ActivitySource::as(ActivitySource::ADMIN, fn () => $mill->fresh()->update(['mill_name' => 'Edited In Admin']));
    ActivitySource::as(ActivitySource::PUBLIC_SUBMISSION, fn () => $mill->fresh()->update(['telephone' => '404-555-0100']));

    Snapshots::capture(now()->subDays(40));
    Snapshots::capture(now()->subDays(10));

    return $user;
}
