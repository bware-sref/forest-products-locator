<?php

namespace App\Console\Commands;

use App\Services\ArcGisEndpointConfig;
use App\Services\MillFileImport;
use Illuminate\Console\Command;
use Throwable;

/**
 * Import a state's mill spreadsheet (CSV or Excel) for a 'file' source in config/arcgis.php, e.g.:
 *   php artisan mills:import-file fl "storage/app/private/2026 Active Florida Wood Mills.csv" --dry-run
 * The same thing as Mills → Import from file in the Filament admin.
 */
class ImportMillFileCommand extends Command
{
    protected $signature = 'mills:import-file
                            {source? : Source key from config/arcgis.php, e.g. fl}
                            {file? : Path to the CSV or Excel file}
                            {--dry-run : Show what the import would do, and stop}
                            {--keep-existing : Keep the state\'s mills from earlier imports instead of replacing them}';

    protected $description = 'Import a state\'s mill spreadsheet through the import pipeline';

    public function handle(): int
    {
        $sources = ArcGisEndpointConfig::fileSources();
        $source = $this->argument('source');
        $file = $this->argument('file');

        if (blank($source) || blank($file)) {
            $this->line('Sources imported from files: '.(implode(', ', array_map(fn ($key, $name) => "{$key} ({$name})", array_keys($sources), $sources)) ?: 'none'));
            $this->error('Usage: mills:import-file <source> <file> [--dry-run] [--keep-existing]');

            return self::FAILURE;
        }

        if (! isset($sources[$source])) {
            $this->error("\"{$source}\" isn't a file source. File sources: ".(implode(', ', array_keys($sources)) ?: 'none').'.');

            return self::FAILURE;
        }

        if (! is_file($file)) {
            $this->error("No such file: {$file}");

            return self::FAILURE;
        }

        try {
            $import = MillFileImport::for($source);
            $rows = $import->read($file);
            $preview = $import->preview($rows);
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $replace = ! $this->option('keep-existing');

        $this->info("{$sources[$source]}: {$preview['rows']} rows read from ".basename($file).'.');

        foreach ($preview['missing_columns'] as $column) {
            $this->warn("Missing column: {$column}");
        }
        foreach ($preview['problems'] as $problem) {
            $this->warn($problem);
        }

        $this->line($replace
            ? "Replaces {$preview['replaced']} mills from earlier imports; keeps {$preview['kept']} added by hand or by public submission."
            : "Keeps all {$preview['replaced']} mills from earlier imports and {$preview['kept']} others: imported mills may be duplicated.");

        if ($this->option('dry-run')) {
            $this->info('Dry run: nothing imported.');

            return self::SUCCESS;
        }

        $started = $import->start($rows, basename($file), replace: $replace);
        $this->info("Queued Import #{$started->id}.");

        return self::SUCCESS;
    }
}
