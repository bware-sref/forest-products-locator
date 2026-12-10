<?php

namespace App\Services;

use App\Enums\ImportStatus;
use App\Imports\MillFileReader;
use App\Jobs\ProcessArcGisImport;
use App\Models\Import;
use App\Models\Mill;
use App\Models\Scopes\ApprovedScope;
use App\Models\State;
use App\Models\User;
use Illuminate\Support\Collection;
use RuntimeException;

/**
 * Imports a state's mill spreadsheet (a 'file' source in config/arcgis.php, e.g. Florida) through the same pipeline
 * as the ArcGIS imports: each row becomes a feature (['properties' => $row]) for the state's mapper, then
 * ProcessArcGisImport → CreateMillFromArcGisFeature → ProcessImportedMills → FinalizeMillImport.
 *
 * Like the ArcGIS imports, replacing removes the state's mills from earlier imports when this one finalizes; mills
 * added by hand or through public submissions (no import_id) are kept.
 */
class MillFileImport
{
    public function __construct(
        public readonly ArcGisEndpointConfig $config,
        private readonly MillFileReader $reader = new MillFileReader,
    ) {
        if (! $config->isFileSource()) {
            throw new RuntimeException("{$config->description} is imported from ArcGIS, not from a file.");
        }
    }

    public static function for(string $key): self
    {
        return new self(ArcGisEndpointConfig::fromKey($key));
    }

    public function state(): State
    {
        return State::where('abbreviation', strtoupper($this->config->key))->first()
            ?? throw new RuntimeException('State "'.strtoupper($this->config->key).'" not found in the states table.');
    }

    /**
     * @return list<array<string, string>>
     */
    public function read(string $path, ?string $extension = null): array
    {
        return $this->reader->rows($path, $extension);
    }

    /**
     * What importing these rows would do, without changing anything.
     *
     * @param  list<array<string, string>>  $rows
     * @return array{rows: int, missing_columns: list<string>, problems: list<string>, replaced: int, kept: int}
     */
    public function preview(array $rows): array
    {
        $mapper = $this->config->mapper();
        $state = $this->state();
        $headers = array_keys($rows[0] ?? []);

        $missingColumns = method_exists($mapper, 'expectedColumns')
            ? array_values(array_diff($mapper->expectedColumns(), $headers))
            : [];

        $problems = [];
        foreach ($rows as $i => $row) {
            $feature = ['properties' => $row];

            if (! $mapper->shouldImport($feature)) {
                continue;
            }

            $mill = $mapper->map($feature);
            $line = $i + 2; // the header is line 1
            $name = $mill['mill_name'] ?? null;

            if ($name === null) {
                $problems[] = "Line {$line}: no company name";
            } elseif (! isset($mill['latitude'], $mill['longitude'])) {
                $problems[] = "Line {$line} ({$name}): missing or invalid coordinates";
            }
        }

        $stateMills = Mill::withoutGlobalScope(ApprovedScope::class)->where('state_id', $state->id);

        return [
            'rows' => \count($rows),
            'missing_columns' => $missingColumns,
            'problems' => $problems,
            'replaced' => (clone $stateMills)->whereNotNull('import_id')->count(),
            'kept' => (clone $stateMills)->whereNull('import_id')->count(),
        ];
    }

    /**
     * Queue the import. The rows are stored as a GeoJSON feature file, as the ArcGIS imports store theirs.
     *
     * @param  list<array<string, string>>  $rows
     */
    public function start(array $rows, ?string $originalFileName = null, ?User $user = null, bool $replace = true): Import
    {
        if ($rows === []) {
            throw new RuntimeException('The file has no rows to import.');
        }

        $path = 'imports/files/'.$this->config->key.'/'.now()->format('Y-m-d_His').'_'.$this->config->key.'.geojson';
        // the state's own ID for each row, when its mapper names one: recorded as the row's raw_feature_id
        $mapper = $this->config->mapper();
        $idColumn = method_exists($mapper, 'sourceIdColumn') ? $mapper->sourceIdColumn() : null;

        $features = Collection::make($rows)->map(fn (array $row): array => array_filter([
            'type' => 'Feature',
            'id' => $idColumn !== null && filled($row[$idColumn] ?? null) ? (string) $row[$idColumn] : null,
            'properties' => $row,
            'geometry' => null,
        ], fn ($value, string $key): bool => $key !== 'id' || $value !== null, ARRAY_FILTER_USE_BOTH));

        (new ArcGisFeatureExporter)->writeGeoJson($features, $path, $this->config->disk);

        $import = Import::create([
            'user_id' => $user?->id,
            'state_id' => $this->state()->id,
            'file_path' => $path,
            'disk' => $this->config->disk,
            'original_file_name' => $originalFileName,
            'model' => Mill::class,
            'status' => ImportStatus::Pending,
            'total_rows' => \count($rows),
            'delete_from_state' => $replace,
            // tells FinalizeMillImport the raw_feature_ids are the state's own stable IDs, so it can match on them
            'config' => $idColumn !== null ? ['source_id_column' => $idColumn] : null,
        ]);

        ProcessArcGisImport::dispatch($import, $this->config->key);

        return $import;
    }
}
