<?php

use App\Enums\ImportStatus;
use App\Filament\Resources\Imports\Pages\ListImports;
use App\Filament\Resources\Mills\Pages\ListMills;
use App\Imports\MillFileReader;
use App\Jobs\ProcessArcGisImport;
use App\Models\Import;
use App\Models\Mill;
use App\Models\State;
use App\Services\ArcGisEndpointConfig;
use App\Services\MillFileImport;
use Filament\Actions\Testing\TestAction;
use Filament\Events\ServingFilament;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Importing a state's mill spreadsheet (Florida's, a 'file' source): reading CSV/Excel, the preview, queueing the
 * import through the ArcGIS pipeline, the artisan command and the Filament action. Made-up rows in Florida's format.
 */
const FL_HEADER = 'FIA Unit,County,ID,Mill Size,Company Name,Latitude dec deg,Longitude dec deg,Mill Type,Species,Status,Contact Name:,Contact Phone #,Fax #,Contact Email Address,Mailing Address,Physical Address,Website';

function floridaCsv(array $lines, bool $windows1252 = false): string
{
    $csv = implode("\r\n", [FL_HEADER, ...$lines])."\r\n";

    return $windows1252 ? mb_convert_encoding($csv, 'Windows-1252', 'UTF-8') : $csv;
}

function floridaCsvFile(string $contents): string
{
    $path = tempnam(sys_get_temp_dir(), 'fl').'.csv';
    file_put_contents($path, $contents);

    return $path;
}

beforeEach(function () {
    Storage::fake('local');
    $this->florida = State::factory()->create(['name' => 'Florida', 'abbreviation' => 'FL']);
    $this->rows = [
        '3,Alachua,1,Small,Example Pine Shavings,29.65,-82.32,Animal Bedding,Softwood,Active,Pat Example,352-555-0100,,pat@example.com,"PO Box 1, Gainesville, FL 32601",SAME,https://example.com',
        "1,Levy,2,Medium,Cedar\u{00A0}Key Lumber ,29.13,-83.03,Sawmill,Hardwood,Active,Sam Example,352-555-0101 / 352-555-0102,,,,\"1 Main St, Cedar Key, FL 32625\",",
    ];
});

describe('reading', function () {
    test('a Windows-1252 CSV from Excel reads as UTF-8, with headers as written and non-breaking spaces trimmed', function () {
        $rows = (new MillFileReader)->rows(floridaCsvFile(floridaCsv($this->rows, windows1252: true)));

        expect($rows)->toHaveCount(2)
            ->and($rows[1]['Company Name'])->toBe('Cedar Key Lumber')
            ->and($rows[1]['Contact Phone #'])->toBe('352-555-0101 / 352-555-0102')
            ->and($rows[0])->toHaveKey('Contact Name:');
    });

    test('a UTF-8 CSV with a byte order mark and blank lines reads cleanly', function () {
        $rows = (new MillFileReader)->rows(floridaCsvFile("\xEF\xBB\xBF".floridaCsv([...$this->rows, ',,,,,,,,,,,,,,,,', ''])));

        expect($rows)->toHaveCount(2)
            ->and(array_key_first($rows[0]))->toBe('FIA Unit');
    });

    test('an Excel file reads the same way, with coordinates unrounded', function () {
        $spreadsheet = new Spreadsheet;
        $spreadsheet->getActiveSheet()->fromArray([
            str_getcsv(FL_HEADER, escape: ''),
            [3, 'Alachua', 1, 'Small', 'Example Pine Shavings', 29.651234, -82.324567, 'Animal Bedding', 'Softwood', 'Active'],
        ]);
        $path = tempnam(sys_get_temp_dir(), 'fl').'.xlsx';
        (new Xlsx($spreadsheet))->save($path);

        $rows = (new MillFileReader)->rows($path);

        expect($rows)->toHaveCount(1)
            ->and($rows[0]['Company Name'])->toBe('Example Pine Shavings')
            ->and($rows[0]['Latitude dec deg'])->toBe('29.651234');
    });

    test('other file types are refused', function () {
        (new MillFileReader)->rows(floridaCsvFile('x'), 'pdf');
    })->throws(RuntimeException::class, 'CSV or Excel');
});

describe('importing', function () {
    test('Florida is a file source, and the ArcGIS command refuses it', function () {
        expect(ArcGisEndpointConfig::fileSources())->toHaveKey('fl')
            ->and(ArcGisEndpointConfig::fromKey('fl')->isFileSource())->toBeTrue();

        $this->artisan('mills:import-arcgis', ['endpoint' => 'fl'])
            ->expectsOutputToContain('mills:import-file fl')
            ->assertFailed();
    });

    test('the preview counts rows and the mills it would replace or keep, and flags problems', function () {
        $earlier = Import::create(['state_id' => $this->florida->id, 'file_path' => 'earlier.geojson', 'original_file_name' => 'earlier.csv', 'model' => Mill::class, 'status' => ImportStatus::Completed]);
        Mill::factory()->for($this->florida)->count(3)->create(['import_id' => $earlier->id]);
        Mill::factory()->for($this->florida)->create(['import_id' => null]);
        $import = MillFileImport::for('fl');

        $preview = $import->preview($import->read(floridaCsvFile(floridaCsv([
            ...$this->rows,
            '1,Levy,3,Small,No Coordinates Inc,,,Sawmill,Softwood,Active,,,,,,,',
            '1,Levy,4,Small,,29.1,-83.1,Sawmill,Softwood,Active,,,,,,,',
        ]))));

        expect($preview)
            ->rows->toBe(4)
            ->replaced->toBe(3)
            ->kept->toBe(1)
            ->missing_columns->toBe([])
            ->problems->toBe(['Line 4 (No Coordinates Inc): missing or invalid coordinates', 'Line 5: no company name']);
    });

    test('renamed columns are reported', function () {
        $import = MillFileImport::for('fl');
        $csv = str_replace('Company Name', 'Business', floridaCsv($this->rows));

        expect($import->preview($import->read(floridaCsvFile($csv)))['missing_columns'])->toBe(['Company Name']);
    });

    test('starting stores the rows as features and queues the pipeline for Florida', function () {
        Bus::fake([ProcessArcGisImport::class]);
        $import = MillFileImport::for('fl');

        $started = $import->start($import->read(floridaCsvFile(floridaCsv($this->rows))), 'florida.csv', replace: true);

        expect($started->fresh())
            ->state_id->toBe($this->florida->id)
            ->original_file_name->toBe('florida.csv')
            ->total_rows->toBe(2)
            ->delete_from_state->toBeTrue()
            ->config->toBe(['source_id_column' => 'ID'])
            ->status->toBe(ImportStatus::Pending);

        $features = json_decode(Storage::disk('local')->get($started->file_path), true)['features'];
        expect($features)->toHaveCount(2)
            ->and($features[0]['properties']['Company Name'])->toBe('Example Pine Shavings')
            // Florida's own ID, which the pipeline stores as mill_raw_imports.raw_feature_id
            ->and($features[0]['id'])->toBe('1')
            ->and($features[1]['id'])->toBe('2');

        Bus::assertDispatched(ProcessArcGisImport::class);
    });

    test('the command dry run changes nothing; without it the import is queued', function () {
        Bus::fake([ProcessArcGisImport::class]);
        $file = floridaCsvFile(floridaCsv($this->rows));

        $this->artisan('mills:import-file', ['source' => 'fl', 'file' => $file, '--dry-run' => true])
            ->expectsOutputToContain('2 rows read')
            ->expectsOutputToContain('Dry run')
            ->assertSuccessful();
        expect(Import::count())->toBe(0);

        $this->artisan('mills:import-file', ['source' => 'fl', 'file' => $file])->assertSuccessful();
        expect(Import::sole()->delete_from_state)->toBeTrue();
        Bus::assertDispatchedTimes(ProcessArcGisImport::class, 1);
    });

    test('the command refuses sources that are not files', function () {
        $this->artisan('mills:import-file', ['source' => 'ga_wood_mills', 'file' => floridaCsvFile('x')])->assertFailed();
    });
});

describe('admin', function () {
    beforeEach(function () {
        Filament::setCurrentPanel(Filament::getPanel('filament'));
        ServingFilament::dispatch();
    });

    test('only mills.import sees the import action and the Imports screen', function () {
        $this->actingAs(filamentUser(['mills.edit']));
        Livewire::test(ListMills::class)->assertActionHidden(TestAction::make('importFile'));
        $this->get('/filament/imports')->assertForbidden();

        $this->actingAs(filamentUser(['mills.edit', 'mills.import']));
        Livewire::test(ListMills::class)->assertActionVisible(TestAction::make('importFile'));
        $this->get('/filament/imports')->assertOk();
    });

    test('uploading a file through the action queues the import, attributed to the user', function () {
        Bus::fake([ProcessArcGisImport::class]);
        $user = filamentUser(['mills.edit', 'mills.import']);
        $this->actingAs($user);

        Livewire::test(ListMills::class)
            ->callAction(TestAction::make('importFile'), [
                'source' => 'fl',
                'file' => UploadedFile::fake()->createWithContent('Florida mills.csv', floridaCsv($this->rows, windows1252: true)),
                'replace' => true,
            ])
            ->assertHasNoFormErrors()
            ->assertNotified();

        expect(Import::sole())
            ->user_id->toBe($user->id)
            ->original_file_name->toBe('Florida mills.csv')
            ->total_rows->toBe(2);
        Bus::assertDispatched(ProcessArcGisImport::class);

        Livewire::test(ListImports::class)->assertCanSeeTableRecords([Import::sole()]);
    });
});
