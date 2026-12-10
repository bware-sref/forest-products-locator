<?php

use App\Models\Mill;

/**
 * Keyboard support for mill marker popups on Mill Map (see onPopupOpen/onPopupClose in ui/map.tsx):
 * focus moves into a popup when it opens, Esc closes it, and focus then goes back to its marker.
 */

/** Content fades in on load; see A11yTest. */
const POPUP_FADE_IN_SECONDS = 2;

/** Describes the focused element, so failures say where focus went. */
const ACTIVE_ELEMENT_JS = <<<'JS'
    (() => {
        const el = document.activeElement;
        if (el.matches('.leaflet-popup')) return 'popup: ' + document.getElementById(el.getAttribute('aria-labelledby'))?.textContent;
        if (el.matches('.leaflet-marker-icon')) return 'marker: ' + el.title;
        return el.tagName;
    })()
JS;

beforeEach(function () {
    // near the map's default center, and far apart enough that they don't cluster
    Mill::factory()->for(namedState('Georgia', 'GA'))->create(['mill_name' => 'Acme Lumber', 'latitude' => 34.9, 'longitude' => -84.5]);
    Mill::factory()->for(namedState('Alabama', 'AL'))->create(['mill_name' => 'Other Mill', 'latitude' => 32.5, 'longitude' => -87.5]);
});

test('opening a popup with the keyboard moves focus into it, labelled by the mill name', function () {
    $page = visit('/mill-map')
        ->wait(POPUP_FADE_IN_SECONDS)
        ->keys('.leaflet-marker-icon[title="Acme Lumber"]', 'Enter')
        ->wait(1);

    expect($page->script(ACTIVE_ELEMENT_JS))->toBe('popup: Acme Lumber')
        ->and($page->script("document.querySelector('.leaflet-popup').getAttribute('role')"))->toBe('dialog');
});

test('Esc closes the popup and returns focus to its marker', function () {
    $page = visit('/mill-map')
        ->wait(POPUP_FADE_IN_SECONDS)
        ->keys('.leaflet-marker-icon[title="Acme Lumber"]', 'Enter')
        ->wait(1)
        ->keys('.leaflet-popup a[href*="mill"]', 'Escape')
        ->wait(1)
        ->assertNotPresent('.leaflet-popup');

    expect($page->script(ACTIVE_ELEMENT_JS))->toBe('marker: Acme Lumber');
});

test('the close button returns focus to the marker', function () {
    $page = visit('/mill-map')
        ->wait(POPUP_FADE_IN_SECONDS)
        ->keys('.leaflet-marker-icon[title="Acme Lumber"]', 'Enter')
        ->wait(1)
        ->keys('.leaflet-popup-close-button', 'Enter')
        ->wait(1)
        ->assertNotPresent('.leaflet-popup');

    expect($page->script(ACTIVE_ELEMENT_JS))->toBe('marker: Acme Lumber');
});

test('Esc on a marker closes its open popup', function () {
    $page = visit('/mill-map')
        ->wait(POPUP_FADE_IN_SECONDS)
        ->keys('.leaflet-marker-icon[title="Acme Lumber"]', 'Enter')
        ->wait(1)
        ->keys('.leaflet-marker-icon[title="Acme Lumber"]', 'Escape')
        ->wait(1)
        ->assertNotPresent('.leaflet-popup');

    expect($page->script(ACTIVE_ELEMENT_JS))->toBe('marker: Acme Lumber');
});

test('Tab goes from the popup to its link, then its close button', function () {
    $page = visit('/mill-map')
        ->wait(POPUP_FADE_IN_SECONDS)
        ->keys('.leaflet-marker-icon[title="Acme Lumber"]', 'Enter')
        ->wait(1)
        ->keys('.leaflet-popup', 'Tab');

    expect($page->script('document.activeElement.textContent.trim()'))->toBe('More Information...');

    $page->keys('.leaflet-popup a[href*="mill"]', 'Tab');

    expect($page->script("document.activeElement.getAttribute('aria-label')"))->toBe('Close popup');
});

test('focus is clearly visible on the popup link and close button, and the mill name search button', function () {
    $page = visit('/mill-map')
        ->wait(POPUP_FADE_IN_SECONDS)
        ->keys('.leaflet-marker-icon[title="Acme Lumber"]', 'Enter')
        ->wait(1)
        ->keys('.leaflet-popup', 'Tab');

    $outline = fn () => $page->script('(() => { const s = getComputedStyle(document.activeElement); return `${s.outlineStyle} ${s.outlineWidth}`; })()');

    expect($outline())->toBe('solid 2px');
    $page->keys('.leaflet-popup a[href*="mill"]', 'Tab')->wait(0.5);
    expect($outline())->toBe('solid 2px');

    // the search button sits next to the "Search mill names" field; wait out its transition-all
    $page->keys('#q', 'Tab')->wait(0.5);
    expect($page->script("document.activeElement.getAttribute('aria-label')"))->toBe('Search mill names')
        ->and($outline())->toBe('solid 2px');
});
