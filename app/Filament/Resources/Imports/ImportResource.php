<?php

namespace App\Filament\Resources\Imports;

use App\Enums\ImportStatus;
use App\Filament\Resources\Imports\Pages\ListImports;
use App\Filament\Resources\Imports\Pages\ViewImport;
use App\Models\Import;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\RepeatableEntry\TableColumn;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/**
 * Mill imports, read-only: ArcGIS fetches and uploaded spreadsheets. Imports run on the queue, so this is where
 * whoever started one sees how it went. Needs mills.import, like starting one.
 */
class ImportResource extends Resource
{
    protected static ?string $model = Import::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowUpTray;

    protected static string|UnitEnum|null $navigationGroup = 'Mills';

    protected static ?int $navigationSort = 4;

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->can('mills.import');
    }

    public static function canViewAny(): bool
    {
        return static::canAccess();
    }

    public static function canView(Model $record): bool
    {
        return static::canAccess();
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function source(Import $import): string
    {
        return $import->original_file_name ?: ($import->api_url ? 'ArcGIS' : '—');
    }

    public static function statusColor(?ImportStatus $status): string
    {
        return match ($status) {
            ImportStatus::Completed => 'success',
            ImportStatus::Failed => 'danger',
            ImportStatus::Processing => 'warning',
            default => 'gray',
        };
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            // imports run on the queue: refresh while one is still going
            ->poll(fn (): ?string => Import::whereIn('status', [ImportStatus::Pending, ImportStatus::Processing])->exists() ? '5s' : null)
            ->columns([
                TextColumn::make('id')->label('#')->sortable(),
                TextColumn::make('created_at')->label('Started')->dateTime()->sortable(),
                TextColumn::make('state.name')->label('State'),
                TextColumn::make('source')->state(fn (Import $record): string => static::source($record))->limit(40),
                TextColumn::make('status')
                    ->badge()
                    ->formatStateUsing(fn (?ImportStatus $state): string => ucfirst($state?->value ?? 'unknown'))
                    ->color(fn (?ImportStatus $state): string => static::statusColor($state)),
                TextColumn::make('total_rows')->label('Rows')->numeric(),
                TextColumn::make('imported_rows')->label('Imported')->numeric(),
                TextColumn::make('failed_rows')->label('Failed')->numeric(),
                TextColumn::make('user.name')->label('By')->placeholder('Command line'),
            ])
            ->filters([
                SelectFilter::make('status')->options(collect(ImportStatus::cases())->mapWithKeys(fn (ImportStatus $s) => [$s->value => ucfirst($s->value)])),
                SelectFilter::make('state_id')->label('State')->relationship('state', 'name'),
            ])
            ->recordActions([
                ViewAction::make(),
            ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()
                ->columns(3)
                ->columnSpanFull()
                ->schema([
                    TextEntry::make('state.name')->label('State'),
                    TextEntry::make('source')->state(fn (Import $record): string => static::source($record)),
                    TextEntry::make('status')
                        ->badge()
                        ->formatStateUsing(fn (?ImportStatus $state): string => ucfirst($state?->value ?? 'unknown'))
                        ->color(fn (?ImportStatus $state): string => static::statusColor($state)),
                    TextEntry::make('created_at')->label('Started')->dateTime(),
                    TextEntry::make('user.name')->label('By')->placeholder('Command line'),
                    TextEntry::make('delete_from_state')
                        ->label('Earlier imports')
                        ->formatStateUsing(fn (?bool $state): string => $state ? 'Replaced' : 'Kept'),
                    TextEntry::make('total_rows')->label('Rows')->numeric(),
                    TextEntry::make('imported_rows')->label('Imported')->numeric(),
                    TextEntry::make('failed_rows')->label('Failed')->numeric(),
                    TextEntry::make('errors')->placeholder('None')->columnSpanFull(),
                ]),
            Section::make('Failed rows')
                ->columnSpanFull()
                ->visible(fn (Import $record): bool => $record->failedRawImports()->exists())
                ->schema([
                    RepeatableEntry::make('failedRawImports')
                        ->hiddenLabel()
                        ->table([
                            TableColumn::make('Mill'),
                            TableColumn::make('Error'),
                        ])
                        ->schema([
                            TextEntry::make('name')->state(fn ($record): string => (string) (collect($record->properties)->first(fn ($v, $k) => \in_array($k, ['Company Name', 'mill_name', 'Mill Name', 'NAME', 'Name'], true)) ?? "Feature {$record->raw_feature_id}")),
                            TextEntry::make('errors'),
                        ]),
                ]),
        ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListImports::route('/'),
            'view' => ViewImport::route('/{record}'),
        ];
    }
}
