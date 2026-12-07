<?php

use App\Models\County;
use App\Models\Mill;
use App\Models\State;
use App\Support\ActivitySource;

/**
 * The Filament panel's brand colors meet WCAG AA in both themes: primary buttons (at rest and hovered), primary
 * badges, links, and the active sidebar item. Filament builds these from the primary palette in
 * FilamentPanelProvider::PRIMARY; Color::hex('#475044') used to give a gray palette with 3.9:1 dark buttons.
 */
const FILAMENT_CONTRAST_JS = <<<'JS'
    ((selector, text) => {
        const el = [...document.querySelectorAll(selector)].find(e => !text || e.textContent.trim() === text);
        if (!el) return null;
        // resolve any color syntax (oklch, var(), etc.) to sRGB through a canvas
        const ctx = document.createElement('canvas').getContext('2d');
        const rgba = color => { ctx.clearRect(0, 0, 1, 1); ctx.fillStyle = '#000'; ctx.fillStyle = color; ctx.fillRect(0, 0, 1, 1); return [...ctx.getImageData(0, 0, 1, 1).data]; };
        const lum = c => { const [r, g, b] = c.slice(0, 3).map(v => { v /= 255; return v <= 0.04045 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4; }); return 0.2126 * r + 0.7152 * g + 0.0722 * b; };
        // the first opaque background up the tree is what the text sits on
        let bg = null;
        for (let node = el; node && !bg; node = node.parentElement) {
            const c = rgba(getComputedStyle(node).backgroundColor);
            if (c[3] === 255 && getComputedStyle(node).backgroundColor !== 'rgba(0, 0, 0, 0)') bg = c;
        }
        bg ??= rgba(getComputedStyle(document.body).backgroundColor);
        const [a, b] = [lum(rgba(getComputedStyle(el).color)), lum(bg)];
        return Math.round((Math.max(a, b) + 0.05) / (Math.min(a, b) + 0.05) * 100) / 100;
    })
    JS;

function filamentContrast($page, string $selector, ?string $text = null): ?float
{
    return $page->script(FILAMENT_CONTRAST_JS.'('.json_encode($selector).', '.json_encode($text).')');
}

beforeEach(function () {
    $georgia = State::factory()->create(['name' => 'Georgia', 'abbreviation' => 'GA']);
    County::forceCreate(['name' => 'Clarke', 'state_id' => $georgia->id]);
    $mill = Mill::factory()->for($georgia)->create();
    $user = filamentUser(['counties.edit', 'mills.edit', 'activity_log.see']);
    $this->actingAs($user);
    ActivitySource::as(ActivitySource::ADMIN, fn () => $mill->update(['mill_name' => 'Renamed']));
});

foreach (['light', 'dark'] as $theme) {
    test("brand colors meet AA contrast in {$theme} mode", function () use ($theme) {
        $setTheme = "document.documentElement.classList.toggle('dark', ".($theme === 'dark' ? 'true' : 'false').')';

        $page = visit('/filament/counties');
        $page->script($setTheme);
        $page->wait(0.5);
        expect(filamentContrast($page, 'a.fi-btn', 'New county'))->toBeGreaterThanOrEqual(4.5)
            ->and(filamentContrast($page, '.fi-sidebar-item.fi-active .fi-sidebar-item-label'))->toBeGreaterThanOrEqual(4.5);
        $page->hover('a.fi-btn.fi-color-primary');
        $page->wait(0.3);
        expect(filamentContrast($page, 'a.fi-btn', 'New county'))->toBeGreaterThanOrEqual(4.5);
        $page->screenshot(filename: date('Y-m-d__')."filament-contrast-counties-{$theme}");

        $page = visit('/filament/activity-log');
        $page->script($setTheme);
        $page->wait(0.5);
        expect(filamentContrast($page, '.fi-badge.fi-color-primary'))->toBeGreaterThanOrEqual(4.5)
            ->and(filamentContrast($page, '.fi-ta-text-item.fi-color-primary'))->toBeGreaterThanOrEqual(4.5);
        $page->screenshot(filename: date('Y-m-d__')."filament-contrast-activity-{$theme}");
    })->group('browser');
}
