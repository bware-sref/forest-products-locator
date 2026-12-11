<?php

/**
 * The Filament Statistics pages in a real browser: every chart draws, the county map draws, nothing errors, in both
 * themes, and switching theme redraws the charts. Screenshots land in tests/Browser/Screenshots/.
 * Needs the network: Basset fetches Chart.js, Leaflet and the county boundaries from jsDelivr on first use.
 */
beforeEach(function () {
    $this->actingAs(seedStatisticsForBrowser());
});

$pages = [
    'overview' => '/filament/statistics/overview',
    'state' => '/filament/statistics/state?state=GA',
    'submissions' => '/filament/statistics/submissions',
    'activity' => '/filament/statistics/activity',
    'similar' => '/filament/statistics/similar',
    'compare' => '/filament/statistics/compare',
];

foreach (['light', 'dark'] as $theme) {
    foreach ($pages as $name => $path) {
        test("the Filament {$name} statistics page draws its charts in {$theme} mode", function () use ($theme, $name, $path) {
            $page = visit($path);
            $page->script("document.documentElement.classList.toggle('dark', ".($theme === 'dark' ? 'true' : 'false').')');
            $page->wait(2);

            $page->assertNoSmoke();

            $expected = $page->script("document.querySelectorAll('[data-stats-chart]').length");
            $drawn = $page->script("typeof Chart === 'undefined' ? 0 : Object.keys(Chart.instances).length");
            expect($drawn)->toBe($expected);
            if ($name !== 'similar') {
                expect($expected)->toBeGreaterThan(0);
            }

            if ($name === 'state') {
                expect($page->script("document.querySelectorAll('.stats-map path.leaflet-interactive').length"))->toBeGreaterThan(0)
                    // counties with no mills take this theme's map-zero color, so the map followed the theme switch
                    ->and($page->script("[...document.querySelectorAll('.stats-map path.leaflet-interactive')].some(p => p.getAttribute('fill') === '".($theme === 'dark' ? '#3f3f46' : '#e4e4e7')."')"))->toBeTrue();

                // the Show mills checkbox hides and shows the dots
                $dots = "document.querySelectorAll('.stats-map path[fill=\"' + getComputedStyle(document.querySelector('.stats-root')).getPropertyValue('--series-2').trim() + '\"]').length";
                expect($page->script($dots))->toBeGreaterThan(0);
                $page->click('[data-stats-map-dots]');
                expect($page->script($dots))->toBe(0);
            }

            // the charts use this theme's surface (Filament's section color), not the other one's
            expect($page->script("getComputedStyle(document.querySelector('.stats-root')).getPropertyValue('--stats-surface').trim()"))
                ->toBe($theme === 'dark' ? '#18181b' : '#ffffff');

            $page->screenshot(fullPage: true, filename: date('Y-m-d__')."filament-statistics-{$name}-{$theme}");
        })->group('browser', 'statistics', 'network');
    }
}
