<?php

use App\Enums\ImportStatus;
use App\Models\County;
use App\Models\Faq;
use App\Models\Import;
use App\Models\Mill;
use App\Models\PageSeo;
use App\Models\User;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Automated accessibility checks (axe-core) on every Filament admin page, in light and dark mode, plus each tab of
 * the state edit page and some open modals (axe skips hidden content, so those need their own visits).
 * Same severity bar as A11yTest (A11Y_LEVEL, default 1: critical + serious).
 *   sail bash -c 'A11Y_LEVEL=3 php artisan test tests/Feature/Browser/FilamentA11yTest.php'
 */

/**
 * Charts and maps draw after load.
 */
const FILAMENT_A11Y_SETTLE_SECONDS = 1;

beforeEach(function () {
    $this->admin = seedStatisticsForBrowser();
    foreach (json_decode(file_get_contents(database_path('data/permissions.json')), true) as $permission) {
        $this->admin->givePermissionTo(Permission::findOrCreate($permission['name'], 'web'));
    }

    $this->state = fullyBuiltState('Florida', 'FL');
    $this->mill = Mill::first();
    $this->county = County::first();
    $this->faq = Faq::factory()->create(['published_at' => now()->subDay(), 'unpublished_at' => null]);
    $this->otherUser = User::factory()->create(['name' => 'Other Admin']);
    $this->role = Role::findOrCreate('State Agent', 'web');
    $this->permission = Permission::first();
    $this->activity = Activity::latest('id')->first();
    PageSeo::factory()->create(['route_name' => 'home']);
    $this->import = Import::create(['state_id' => $this->state->id, 'file_path' => 'x.geojson', 'original_file_name' => 'Florida mills.csv', 'model' => Mill::class, 'status' => ImportStatus::Completed, 'total_rows' => 3, 'imported_rows' => 3, 'failed_rows' => 0, 'delete_from_state' => true, 'user_id' => $this->admin->id]);

    $this->actingAs($this->admin);
});

$pages = [
    'dashboard' => fn () => '/admin',
    'profile' => fn () => '/admin/profile',
    'faqs' => fn () => '/admin/faqs',
    'faq create' => fn () => '/admin/faqs/create',
    'faq view' => fn () => '/admin/faqs/'.test()->faq->id,
    'faq edit' => fn () => '/admin/faqs/'.test()->faq->id.'/edit',
    'mills' => fn () => '/admin/mills',
    'mill create' => fn () => '/admin/mills/create',
    'mill view' => fn () => '/admin/mills/'.test()->mill->getRouteKey(),
    'mill edit' => fn () => '/admin/mills/'.test()->mill->getRouteKey().'/edit',
    'imports' => fn () => '/admin/imports',
    'import view' => fn () => '/admin/imports/'.test()->import->id,
    'mill types' => fn () => '/admin/mill-types',
    'wood species' => fn () => '/admin/wood-species',
    'counties' => fn () => '/admin/counties',
    'county view' => fn () => '/admin/counties/'.test()->county->id,
    'county edit' => fn () => '/admin/counties/'.test()->county->id.'/edit',
    'states' => fn () => '/admin/states',
    'state create' => fn () => '/admin/states/create',
    'page seo' => fn () => '/admin/page-seo',
    'users' => fn () => '/admin/users',
    'user create' => fn () => '/admin/users/create',
    'user view' => fn () => '/admin/users/'.test()->otherUser->id,
    'user edit' => fn () => '/admin/users/'.test()->otherUser->id.'/edit',
    'roles' => fn () => '/admin/roles',
    'role view' => fn () => '/admin/roles/'.test()->role->id,
    'role edit' => fn () => '/admin/roles/'.test()->role->id.'/edit',
    'permissions' => fn () => '/admin/permissions',
    'permission edit' => fn () => '/admin/permissions/'.test()->permission->id.'/edit',
    'activity log' => fn () => '/admin/activity-log',
    'activity entry' => fn () => '/admin/activity-log/'.test()->activity->id,
    'statistics overview' => fn () => '/admin/statistics/overview',
    'statistics by state' => fn () => '/admin/statistics/state?state=GA',
    'statistics submissions' => fn () => '/admin/statistics/submissions',
    'statistics activity' => fn () => '/admin/statistics/activity',
    'statistics similar names' => fn () => '/admin/statistics/similar',
    'statistics compare states' => fn () => '/admin/statistics/compare',
];

test('filament pages have no accessibility issues', function (Closure $url) {
    visit($url())
        ->wait(FILAMENT_A11Y_SETTLE_SECONDS)
        ->assertNoAccessibilityIssues(a11yLevel());
})->with($pages)->group('a11y', 'filament');

test('filament pages have no accessibility issues in dark mode', function (Closure $url) {
    visit($url())
        ->inDarkMode()
        ->wait(FILAMENT_A11Y_SETTLE_SECONDS)
        ->assertNoAccessibilityIssues(a11yLevel());
})->with($pages)->group('a11y', 'filament');

test('each state edit tab has no accessibility issues', function (string $tab) {
    visit('/admin/states/'.test()->state->id."/edit?tab={$tab}::data::tab")
        ->wait(FILAMENT_A11Y_SETTLE_SECONDS)
        ->assertNoAccessibilityIssues(a11yLevel());
})->with(['hero', 'contacts', 'forest-overview', 'economic-impact', 'forestry-agency', 'seo', 'state'])->group('a11y', 'filament');

test('open modals have no accessibility issues', function (Closure $url, string $button) {
    visit($url())
        ->click($button)
        ->wait(FILAMENT_A11Y_SETTLE_SECONDS)
        ->assertNoAccessibilityIssues(a11yLevel());
})->with([
    'mill import' => [fn () => '/admin/mills', 'button[wire\\:click*="mountAction(\'importFile\'"]'],
    'mill type create' => [fn () => '/admin/mill-types', 'button[wire\\:click*="mountAction(\'create\'"]'],
    'page seo create' => [fn () => '/admin/page-seo', 'button[wire\\:click*="mountAction(\'create\'"]'],
    'state contact create' => [fn () => '/admin/states/'.test()->state->id.'/edit?tab=contacts::data::tab', '[wire\\:name$="StateContactsRelationManager"] button[wire\\:click*="mountAction(\'create\'"]'],
    'assistance category create' => [fn () => '/admin/states/'.test()->state->id.'/edit?tab=forestry-agency::data::tab', '[wire\\:name$="StateAssistanceCategoriesRelationManager"] button[wire\\:click*="mountAction(\'create\'"]'],
])->group('a11y', 'filament');

test('the login page has no accessibility issues', function () {
    auth()->logout();

    visit('/admin/login')->assertNoAccessibilityIssues(a11yLevel());
})->group('a11y', 'filament');

test('the two-factor setup page has no accessibility issues', function () {
    // everyone who hasn't set up two-factor sign-in is sent here before they can use the panel
    $newcomer = User::factory()->withoutAppAuthentication()->create();
    $newcomer->givePermissionTo('mills.see');
    $this->actingAs($newcomer);

    visit('/admin/multi-factor-authentication/set-up')
        ->assertSee('authenticator app')
        ->assertNoAccessibilityIssues(a11yLevel());
})->group('a11y', 'filament');
