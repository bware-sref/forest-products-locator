<?php

use App\Enums\PublicationStatus;
use App\Models\Mill;
use App\Models\MillEdit;
use App\Models\MillType;
use App\Models\State;

/**
 * Statistics pages: who can open what, and that every page renders.
 * The numbers themselves come from App\Statistics\StatisticsPages and are tested in tests/Feature/Statistics/StatisticsTest.php.
 */
beforeEach(function () {
    $this->georgia = State::factory()->create(['name' => 'Georgia', 'abbreviation' => 'GA']);
    $this->alabama = State::factory()->create(['name' => 'Alabama', 'abbreviation' => 'AL']);
});

test('every page needs statistics.see', function (string $path) {
    $this->actingAs(filamentUser(['mills.see']))
        ->get("/admin/statistics/{$path}")
        ->assertForbidden();
})->with(['overview', 'state', 'submissions', 'activity', 'similar', 'compare']);

test('every page renders with data', function (string $path) {
    $mills = Mill::factory()->count(3)->for($this->georgia)->create();
    Mill::factory()->for($this->alabama)->create();
    MillEdit::factory()->for($mills[0])->withChanges(['email' => 'new@example.com'])->create();
    MillEdit::factory()->newBusiness(['state_id' => $this->georgia->id])->create(['status' => PublicationStatus::Rejected, 'reviewed_at' => now()]);
    $this->actingAs(filamentUser(['statistics.see', 'statistics.compare_states', 'mills.edit', 'activity_log.see']));
    $mills[1]->update(['mill_name' => 'Renamed']);

    $response = $this->get("/admin/statistics/{$path}")
        ->assertOk()
        ->assertSee('data-stats-chart', false);

    // Check that the page loads the statistics.js Vite entry, which draws the charts. A plain
    // assertSee('statistics.js') only passes with the dev server (public/hot); built assets are hashed
    // (statistics-<hash>.js), as on CI. A bare 'statistics' would match the sidebar links, so the pattern is
    // anchored to a <script> tag's src: the \s keeps it from matching data-src, and the "/" and closing
    // quote keep it to a script URL.
    expect($response->getContent())->toMatch('#<script[^>]*\ssrc="[^"]*/statistics(-[\w-]+)?\.js"#');
})->with([
    'overview' => 'overview',
    'by state' => 'state?state=GA',
    'submissions' => 'submissions',
    'submissions for a state' => 'submissions?state=GA',
    'activity' => 'activity',
    'activity for a state' => 'activity?state=GA',
    'compare' => 'compare',
]);

test('every page renders with no data at all', function (string $path) {
    $this->actingAs(filamentUser(['statistics.see', 'statistics.compare_states']))
        ->get("/admin/statistics/{$path}")
        ->assertOk();
})->with(['overview', 'submissions', 'activity', 'similar', 'compare']);

test('the cluster opens on the Overview', function () {
    $this->actingAs(filamentUser(['statistics.see']))
        ->get('/admin/statistics')
        ->assertRedirect('/admin/statistics/overview');
});

test('By State with no states that have mills is a 404', function () {
    $this->actingAs(filamentUser(['statistics.see']))
        ->get('/admin/statistics/state')
        ->assertNotFound();
});

test('By State is titled with the state and has its county map', function () {
    Mill::factory()->for($this->georgia)->create(['mill_name' => 'Peach Lumber']);

    $this->actingAs(filamentUser(['statistics.see']))
        ->get('/admin/statistics/state?state=GA')
        ->assertOk()
        ->assertSee('<h1', false)
        ->assertSee('Georgia')
        ->assertSee('Peach Lumber');
});

test('Compare States needs statistics.compare_states, and its tab only shows with it', function () {
    Mill::factory()->for($this->georgia)->create();
    $this->actingAs(filamentUser(['statistics.see']));

    $this->get('/admin/statistics/compare')->assertForbidden();
    $this->get('/admin/statistics/overview')->assertOk()->assertDontSee('Compare States');
});

test('a State Agent sees their own state by default and can\'t open another', function () {
    Mill::factory()->for($this->georgia)->create(['mill_name' => 'Peach Lumber']);
    Mill::factory()->for($this->alabama)->create(['mill_name' => 'Yellowhammer Timber']);
    $this->actingAs(filamentStateAgent($this->georgia->id, ['statistics.see']));

    $this->get('/admin/statistics/state')->assertOk()->assertSee('Peach Lumber');
    $this->get('/admin/statistics/state?state=AL')->assertForbidden();
});

test('a State Agent only gets a link to their own state on the Overview', function () {
    Mill::factory()->for($this->georgia)->create();
    Mill::factory()->for($this->alabama)->create();
    $this->actingAs(filamentStateAgent($this->georgia->id, ['statistics.see']));

    $this->get('/admin/statistics/overview')
        ->assertOk()
        ->assertSee('/admin/statistics/state?state=GA', false)
        ->assertDontSee('/admin/statistics/state?state=AL', false);
});

test('links go to the panel\'s pages for each thing', function () {
    $mill = Mill::factory()->for($this->georgia)->create();
    $this->actingAs(filamentUser(['statistics.see', 'mills.edit', 'activity_log.see']));

    $this->get('/admin/statistics/state?state=GA')
        ->assertOk()
        ->assertSee("/admin/mills/{$mill->id}/edit", false)
        ->assertSee('/admin/mills?filters', false)
        ->assertSee('/admin/statistics/submissions?state=GA', false);

    $this->get('/admin/statistics/activity')->assertOk()->assertSee('/admin/activity-log', false);
});

test('Similar Names links names to their list only with edit permission', function () {
    $type = MillType::factory()->create(['name' => 'Pulp & Paper']);
    MillType::factory()->create(['name' => 'Pulp Paper']);

    $this->actingAs(filamentUser(['statistics.see']))
        ->get('/admin/statistics/similar')
        ->assertOk()
        ->assertSee('Pulp &amp; Paper, Pulp Paper', false)
        ->assertDontSee('/admin/mill-types?search=', false);

    $this->actingAs(filamentUser(['statistics.see', 'mill_types.edit']))
        ->get('/admin/statistics/similar')
        ->assertOk()
        ->assertSee('/admin/mill-types?search=Pulp%20%26%20Paper', false);
});

describe('the state page link on By State', function () {
    beforeEach(function () {
        Mill::factory()->for($this->georgia)->create();
    });

    test('it opens the state\'s edit screen', function () {
        $this->actingAs(filamentUser(['statistics.see', 'states.edit']))
            ->get('/admin/statistics/state?state=GA')
            ->assertOk()
            ->assertSee("/admin/states/{$this->georgia->id}/edit", false);
    });

    test('a State Agent who edits their state\'s page gets it', function () {
        $this->actingAs(filamentStateAgent($this->georgia->id, ['statistics.see', 'state_pages.edit']))
            ->get('/admin/statistics/state?state=GA')
            ->assertSee("/admin/states/{$this->georgia->id}/edit", false);
    });

    test('someone who can\'t edit the state doesn\'t', function () {
        $this->actingAs(filamentUser(['statistics.see', 'state_pages.see']))
            ->get('/admin/statistics/state?state=GA')
            ->assertOk()
            ->assertDontSee('Edit the state page');
    });
});
