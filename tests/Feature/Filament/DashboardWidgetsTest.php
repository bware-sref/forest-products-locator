<?php

use App\Enums\ImportStatus;
use App\Enums\PublicationStatus;
use App\Enums\UserRoles;
use App\Filament\Widgets\PendingMillEdits;
use App\Filament\Widgets\RecentImports;
use App\Models\Mill;
use App\Models\MillEdit;
use App\Models\State;
use Filament\Events\ServingFilament;
use Filament\Facades\Filament;
use Livewire\Livewire;

/**
 * Dashboard: mill edits waiting for review (supers, admins, state agents for their own state) and recent imports
 * (whoever can see Imports).
 */
beforeEach(function () {
    Filament::setCurrentPanel('filament');
    ServingFilament::dispatch();
    $this->georgia = State::factory()->create(['name' => 'Georgia', 'abbreviation' => 'GA']);
    $this->alabama = State::factory()->create(['name' => 'Alabama', 'abbreviation' => 'AL']);

    $georgiaMill = Mill::factory()->create(['state_id' => $this->georgia->id, 'mill_name' => 'Pine Ridge Lumber']);
    $alabamaMill = Mill::factory()->create(['state_id' => $this->alabama->id]);
    $this->georgiaEdit = MillEdit::factory()->for($georgiaMill)->withChanges(['email' => 'new@example.com', 'web_site' => 'https://new.example'])->create();
    $this->alabamaEdit = MillEdit::factory()->for($alabamaMill)->withChanges(['email' => 'new@example.com'])->create();
    $this->georgiaNew = MillEdit::factory()->newBusiness(['state_id' => $this->georgia->id, 'mill_name' => 'Oak Hollow Sawmill'])->create();
    $this->alabamaNew = MillEdit::factory()->newBusiness(['state_id' => $this->alabama->id])->create();
    $this->reviewed = MillEdit::factory()->for($georgiaMill)->withChanges(['email' => 'old@example.com'])->create(['status' => PublicationStatus::Approved]);
});

describe('pending mill edits', function () {
    test('superadmins and administrators see every state\'s, and nothing already reviewed', function (UserRoles $role) {
        $this->actingAs(filamentUser([], $role));

        Livewire::test(PendingMillEdits::class)
            ->assertCanSeeTableRecords([$this->georgiaEdit, $this->alabamaEdit, $this->georgiaNew, $this->alabamaNew])
            ->assertCanNotSeeTableRecords([$this->reviewed]);
    })->with([UserRoles::SUPER, UserRoles::ADMIN]);

    test('a state agent sees their own state\'s, new businesses included', function () {
        $this->actingAs(filamentStateAgent($this->georgia->id, []));

        Livewire::test(PendingMillEdits::class)
            ->assertCanSeeTableRecords([$this->georgiaEdit, $this->georgiaNew])
            ->assertCanNotSeeTableRecords([$this->alabamaEdit, $this->alabamaNew]);
    });

    test('other users don\'t get the list', function () {
        $this->actingAs(filamentUser(['mills.edit'], UserRoles::EDITOR));

        expect(PendingMillEdits::canView())->toBeFalse();
    });

    test('rows show the mill, its state and what changed, and link to the review page', function () {
        $this->actingAs(filamentUser([], UserRoles::ADMIN));

        Livewire::test(PendingMillEdits::class)
            ->assertTableColumnStateSet('mill', 'Pine Ridge Lumber', $this->georgiaEdit)
            ->assertTableColumnStateSet('state', 'Georgia', $this->georgiaEdit)
            ->assertTableColumnStateSet('changes', 'Email, Web Site', $this->georgiaEdit)
            ->assertTableColumnStateSet('mill', 'Oak Hollow Sawmill', $this->georgiaNew)
            ->assertTableColumnStateSet('state', 'Georgia', $this->georgiaNew)
            ->assertTableActionHasUrl('review', route('mill-edits.show', $this->georgiaEdit), $this->georgiaEdit)
            ->assertTableActionShouldOpenUrlInNewTab('review', $this->georgiaEdit)
            ->assertSeeHtml('target="_blank"')
            ->assertSeeHtml('aria-label="Review Pine Ridge Lumber (opens in a new tab)"');

        expect(route('mill-edits.show', $this->georgiaEdit))->toEndWith('/mill-edits/'.$this->georgiaEdit->review_hash);
    });

    test('an old edit without a review hash is listed without a link', function () {
        $this->actingAs(filamentUser([], UserRoles::ADMIN));
        $old = MillEdit::factory()->for(Mill::factory()->create(['state_id' => $this->georgia->id]))->withChanges(['email' => 'x@example.com'])->create();
        $old->forceFill(['review_hash' => null])->saveQuietly();

        Livewire::test(PendingMillEdits::class)
            ->assertCanSeeTableRecords([$old])
            ->assertTableActionHidden('review', $old)
            ->assertSee('No review page');
    });

    test('the dashboard shows it', function () {
        $this->actingAs(filamentUser([], UserRoles::ADMIN))
            ->get('/filament')
            ->assertOk()
            ->assertSeeLivewire(PendingMillEdits::class);
    });
});

describe('recent imports', function () {
    test('it needs the Imports screen\'s permission', function () {
        $this->actingAs(filamentUser([], UserRoles::ADMIN));
        expect(RecentImports::canView())->toBeFalse();

        $this->actingAs(filamentUser(['mills.import'], UserRoles::ADMIN));
        expect(RecentImports::canView())->toBeTrue();
    });

    test('it lists the last five imports, newest first', function () {
        $this->actingAs(filamentUser(['mills.import'], UserRoles::ADMIN));
        $imports = collect(range(1, 6))->map(fn () => makeImport($this->georgia->id, ['status' => ImportStatus::Completed]));
        $failed = makeImport($this->alabama->id, ['status' => ImportStatus::Failed, 'failed_rows' => 3]);

        Livewire::test(RecentImports::class)
            ->assertCanSeeTableRecords([$failed, ...$imports->slice(-4)->reverse()], inOrder: true)
            ->assertCanNotSeeTableRecords($imports->take(2))
            ->assertTableColumnStateSet('failed_rows', 3, $failed);
    });
});
