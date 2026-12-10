<?php

namespace App\Filament\Resources\Mills\Actions;

use App\Filament\Resources\Imports\ImportResource;
use App\Services\ArcGisEndpointConfig;
use App\Services\MillFileImport;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Wizard\Step;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\HtmlString;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Throwable;

/**
 * Mills → Import from file: upload a state's spreadsheet (a 'file' source in config/arcgis.php, e.g. Florida),
 * check what it would do, then queue it (MillFileImport). Needs mills.import (Superadmins and Administrators).
 * The same thing as `php artisan mills:import-file`.
 */
class ImportMillFileAction
{
    public static function make(): Action
    {
        return Action::make('importFile')
            ->label('Import from file')
            ->icon(Heroicon::OutlinedArrowUpTray)
            ->color('gray')
            ->visible(fn (): bool => static::allowed() && ArcGisEndpointConfig::fileSources() !== [])
            ->authorize(fn (): bool => static::allowed())
            ->modalHeading('Import mills from a file')
            ->modalSubmitActionLabel('Import')
            ->steps([
                Step::make('File')
                    ->schema([
                        Select::make('source')
                            ->label('State')
                            ->options(ArcGisEndpointConfig::fileSources())
                            ->default(array_key_first(ArcGisEndpointConfig::fileSources()))
                            ->required()
                            ->native(false),
                        FileUpload::make('file')
                            ->label('Spreadsheet')
                            ->helperText('CSV or Excel (.xlsx), with the column headings the state uses.')
                            ->acceptedFileTypes([
                                'text/csv', 'text/plain', 'application/csv', 'application/vnd.ms-excel',
                                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                            ])
                            ->maxSize(10240)
                            // read straight from the upload; the rows are stored with the import
                            ->storeFiles(false)
                            ->required(),
                    ]),
                Step::make('Check')
                    ->schema([
                        Text::make(fn (Get $get): HtmlString => static::summary($get('source'), $get('file'))),
                        Toggle::make('replace')
                            ->label('Replace mills from earlier imports')
                            ->helperText('Recommended. Off keeps them, which duplicates mills that are in both. Mills added by hand or through public submissions are kept either way.')
                            ->default(true),
                    ]),
            ])
            ->action(function (array $data): void {
                $file = static::upload($data['file'] ?? null);
                $import = MillFileImport::for($data['source']);

                $started = $import->start(
                    $import->read($file->getRealPath(), $file->getClientOriginalExtension()),
                    $file->getClientOriginalName(),
                    auth()->user(),
                    (bool) ($data['replace'] ?? true),
                );

                Notification::make()
                    ->success()
                    ->title("Import #{$started->id} started")
                    ->body('It runs in the background; the mills appear once it finishes.')
                    ->actions([
                        Action::make('view')->label('Follow it in Imports')->url(ImportResource::getUrl('view', ['record' => $started])),
                    ])
                    ->send();
            });
    }

    public static function allowed(): bool
    {
        return (bool) auth()->user()?->can('mills.import');
    }

    /**
     * The upload, from the form's state (keyed by upload ID) or the submitted data.
     */
    private static function upload(mixed $state): ?TemporaryUploadedFile
    {
        $file = \is_array($state) ? reset($state) : $state;

        return $file instanceof TemporaryUploadedFile ? $file : null;
    }

    private static function summary(?string $source, mixed $state): HtmlString
    {
        $file = static::upload($state);

        if (blank($source) || ! $file) {
            return new HtmlString('<p>Choose a state and a file first.</p>');
        }

        try {
            $import = MillFileImport::for($source);
            $preview = $import->preview($import->read($file->getRealPath(), $file->getClientOriginalExtension()));
        } catch (Throwable $e) {
            return new HtmlString('<p><strong>Can\'t read this file:</strong> '.e($e->getMessage()).'</p>');
        }

        $items = [
            e("{$preview['rows']} rows read from ".$file->getClientOriginalName().'.'),
            e("{$preview['replaced']} mills from earlier imports would be replaced; {$preview['kept']} added by hand or through public submissions are kept."),
        ];

        if ($preview['missing_columns'] !== []) {
            $items[] = '<strong>Missing columns</strong> (check the headings): '.e(implode(', ', $preview['missing_columns']));
        }

        foreach ($preview['problems'] as $problem) {
            $items[] = '<strong>Will likely fail:</strong> '.e($problem);
        }

        if ($preview['missing_columns'] === [] && $preview['problems'] === []) {
            $items[] = 'No problems found.';
        }

        return new HtmlString('<ul style="list-style: disc; padding-inline-start: 1.25rem; display: grid; gap: 0.25rem;"><li>'.implode('</li><li>', $items).'</li></ul>');
    }
}
