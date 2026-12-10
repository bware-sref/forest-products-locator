<?php

use App\Models\County;

/**
 * The Statistics pages in a real browser: every chart draws (Chart.js), the county map draws (Leaflet), nothing
 * errors, in both themes. Screenshots land in tests/Browser/Screenshots/ for a visual check.
 * Needs the network: Basset fetches Chart.js, Leaflet and the county boundaries from jsDelivr on first use.
 */
beforeEach(function () {
    // see UploadFieldContrastTest for why not actingAs($user, 'backpack')
    backpack_auth()->setUser(seedStatisticsForBrowser());
});

$pages = [
    'overview' => '/admin/statistics',
    'state' => '/admin/statistics/state/GA',
    'submissions' => '/admin/statistics/submissions',
    'activity' => '/admin/statistics/activity',
    'compare' => '/admin/statistics/compare',
];

foreach (['light', 'dark'] as $theme) {
    foreach ($pages as $name => $path) {
        test("the {$name} statistics page draws its charts in {$theme} mode", function () use ($theme, $name, $path) {
            $page = visit($path);
            $page->script("document.documentElement.setAttribute('data-bs-theme', '{$theme}')");
            $page->wait(2);

            $page->assertNoSmoke();

            $expected = $page->script("document.querySelectorAll('[data-stats-chart]').length");
            $drawn = $page->script('Object.keys(Chart.instances).length');
            expect($expected)->toBeGreaterThan(0)
                ->and($drawn)->toBe($expected);

            if ($name === 'state') {
                expect($page->script("document.querySelectorAll('.stats-map path.leaflet-interactive').length"))->toBeGreaterThan(0);
            }

            $page->screenshot(fullPage: true, filename: date('Y-m-d__')."statistics-{$name}-{$theme}");
        })->group('browser', 'statistics', 'network');
    }
}
