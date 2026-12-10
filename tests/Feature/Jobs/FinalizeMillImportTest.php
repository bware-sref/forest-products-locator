<?php

use App\Enums\ImportStatus;
use App\Enums\MillRawImportStatus;
use App\Enums\PublicationStatus;
use App\Jobs\FinalizeMillImport;
use App\Models\Import;
use App\Models\Mill;
use App\Models\MillRawImport;
use App\Models\State;

beforeEach(function () {
    $this->alabama = State::forceCreate(['name' => 'Alabama', 'abbreviation' => 'AL']);
    $this->georgia = State::forceCreate(['name' => 'Georgia', 'abbreviation' => 'GA']);

    $this->oldImport = makeImport($this->alabama->id, ['status' => ImportStatus::Completed]);
    $this->newImport = makeImport($this->alabama->id);

    $approved = ['status' => PublicationStatus::Approved];

    $this->fromOldImport = makePendingMill(['state_id' => $this->alabama->id, 'import_id' => $this->oldImport->id, ...$approved]);
    $this->fromNewImport = makePendingMill(['state_id' => $this->alabama->id, 'import_id' => $this->newImport->id]);
    $this->userSubmitted = makePendingMill(['state_id' => $this->alabama->id, ...$approved]);
    $this->otherState = makePendingMill(['state_id' => $this->georgia->id, 'import_id' => $this->oldImport->id, ...$approved]);
});

test('it publishes the import\'s mills and marks the import completed', function () {
    (new FinalizeMillImport($this->newImport->id, $this->alabama->id))->handle();

    expect(freshMill($this->fromNewImport)->status)->toBe(PublicationStatus::Approved)
        ->and($this->newImport->fresh()->status)->toBe(ImportStatus::Completed);
});

test('with deleteFromState, it replaces the state\'s previously imported mills', function () {
    (new FinalizeMillImport($this->newImport->id, $this->alabama->id, deleteFromState: true))->handle();

    expect(freshMill($this->fromOldImport))->toBeNull()
        ->and(freshMill($this->fromNewImport))->not->toBeNull();
});

test('deleteFromState keeps user-submitted mills and other states\' mills', function () {
    (new FinalizeMillImport($this->newImport->id, $this->alabama->id, deleteFromState: true))->handle();

    expect(freshMill($this->userSubmitted))->not->toBeNull()
        ->and(freshMill($this->otherState))->not->toBeNull();
});

test('without deleteFromState, older imported mills are kept', function () {
    (new FinalizeMillImport($this->newImport->id, $this->alabama->id, deleteFromState: false))->handle();

    expect(freshMill($this->fromOldImport))->not->toBeNull();
});

test('with no state, nothing is deleted even if deleteFromState is set', function () {
    (new FinalizeMillImport($this->newImport->id, stateId: null, deleteFromState: true))->handle();

    expect(freshMill($this->fromOldImport))->not->toBeNull()
        ->and(freshMill($this->fromNewImport)->status)->toBe(PublicationStatus::Approved);
});

test('only pending mills from the import are published', function () {
    $invalid = makePendingMill(['import_id' => $this->newImport->id, 'status' => PublicationStatus::Invalid]);

    (new FinalizeMillImport($this->newImport->id, $this->alabama->id))->handle();

    expect(freshMill($invalid)->status)->toBe(PublicationStatus::Invalid);
});

describe('mill page URLs', function () {
    // a mill as a past or present import made it: with the raw row it came from
    function importedMill(Import $import, array $attributes, ?string $sourceId = null): Mill
    {
        $raw = MillRawImport::create([
            'import_id' => $import->id,
            'raw_feature_id' => $sourceId,
            'geojson' => ['type' => 'Feature', 'properties' => []],
            'status' => MillRawImportStatus::Processed,
        ]);

        return makePendingMill(['state_id' => $import->state_id, 'import_id' => $import->id, 'mill_raw_import_id' => $raw->id, ...$attributes]);
    }

    beforeEach(function () {
        $this->approved = ['status' => PublicationStatus::Approved];
        $this->finalize = fn () => (new FinalizeMillImport($this->newImport->id, $this->alabama->id, deleteFromState: true))->handle();
    });

    test('a re-imported mill keeps its URL', function () {
        $old = importedMill($this->oldImport, ['mill_name' => 'Pine Ridge Lumber', 'county_name' => 'Baldwin', ...$this->approved]);
        $new = importedMill($this->newImport, ['mill_name' => 'Pine Ridge Lumber', 'county_name' => 'Baldwin']);
        expect($new->match_id)->not->toBe($old->match_id);

        ($this->finalize)();

        expect(freshMill($new)->match_id)->toBe($old->match_id)
            ->and(freshMill($new)->status)->toBe(PublicationStatus::Approved);
    });

    test('with the state\'s own row IDs, a renamed mill keeps its URL', function () {
        $config = ['config' => ['source_id_column' => 'ID']];
        $this->oldImport->update($config);
        $this->newImport->update($config);
        $old = importedMill($this->oldImport, ['mill_name' => 'Pine Ridge Lumber', ...$this->approved], sourceId: '7');
        $new = importedMill($this->newImport, ['mill_name' => 'Pine Ridge Lumber & Pallet'], sourceId: '7');

        ($this->finalize)();

        expect(freshMill($new)->match_id)->toBe($old->match_id);
    });

    test('ArcGIS feature IDs alone don\'t match mills', function () {
        $old = importedMill($this->oldImport, ['mill_name' => 'Pine Ridge Lumber', ...$this->approved], sourceId: '7');
        $new = importedMill($this->newImport, ['mill_name' => 'Oak Hollow Sawmill'], sourceId: '7');
        $generated = $new->match_id;

        ($this->finalize)();

        expect(freshMill($new)->match_id)->toBe($generated);
    });

    test('mills with the same name in different counties don\'t match', function () {
        $old = importedMill($this->oldImport, ['mill_name' => 'Pine Ridge Lumber', 'county_name' => 'Baldwin', ...$this->approved]);
        $new = importedMill($this->newImport, ['mill_name' => 'Pine Ridge Lumber', 'county_name' => 'Mobile']);
        $generated = $new->match_id;

        ($this->finalize)();

        expect(freshMill($new)->match_id)->toBe($generated);
    });

    test('ambiguous matches get no inherited URL', function () {
        $same = ['mill_name' => 'Pine Ridge Lumber', 'county_name' => 'Baldwin'];
        importedMill($this->oldImport, [...$same, ...$this->approved]);
        importedMill($this->oldImport, [...$same, ...$this->approved]);
        $new = importedMill($this->newImport, $same);
        $generated = $new->match_id;

        ($this->finalize)();

        expect(freshMill($new)->match_id)->toBe($generated);
    });

    test('URLs of mills that aren\'t being replaced are never taken', function () {
        $manual = makePendingMill(['state_id' => $this->alabama->id, 'mill_name' => 'Pine Ridge Lumber', 'county_name' => 'Baldwin', ...$this->approved]);
        $new = importedMill($this->newImport, ['mill_name' => 'Pine Ridge Lumber', 'county_name' => 'Baldwin']);
        $generated = $new->match_id;

        ($this->finalize)();

        expect(freshMill($new)->match_id)->toBe($generated)
            ->and(freshMill($manual)->match_id)->not->toBe($generated);
    });

    test('without deleteFromState, no URLs move', function () {
        $old = importedMill($this->oldImport, ['mill_name' => 'Pine Ridge Lumber', 'county_name' => 'Baldwin', ...$this->approved]);
        $new = importedMill($this->newImport, ['mill_name' => 'Pine Ridge Lumber', 'county_name' => 'Baldwin']);
        $generated = $new->match_id;

        (new FinalizeMillImport($this->newImport->id, $this->alabama->id, deleteFromState: false))->handle();

        expect(freshMill($new)->match_id)->toBe($generated)
            ->and(freshMill($old)->match_id)->not->toBe($generated);
    });
});
