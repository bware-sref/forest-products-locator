<?php

namespace App\Filament\Widgets;

use App\Enums\ImportStatus;
use App\Filament\Resources\Imports\ImportResource;
use App\Models\Import;
use Filament\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;

/**
 * The last few mill imports on the dashboard, for whoever can see the Imports screen: imports run on the queue,
 * so this is where a finished (or failed) one shows up.
 */
class RecentImports extends TableWidget
{
    protected static ?int $sort = 3;

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        return ImportResource::canViewAny();
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading('Recent imports')
            ->query(fn (): Builder => Import::query()->with('state:id,name')->latest('id')->limit(5))
            ->paginated(false)
            // imports run on the queue: refresh while one is still going
            ->poll(fn (): ?string => Import::whereIn('status', [ImportStatus::Pending, ImportStatus::Processing])->exists() ? '5s' : null)
            ->recordUrl(fn (Import $record): string => ImportResource::getUrl('view', ['record' => $record]))
            ->emptyStateHeading('No imports yet')
            ->headerActions([
                Action::make('all')->label('All imports')->link()->url(ImportResource::getUrl('index')),
            ])
            ->columns([
                TextColumn::make('created_at')->label('Started')->since()->dateTimeTooltip(),
                TextColumn::make('state.name')->label('State'),
                TextColumn::make('source')->state(fn (Import $record): string => ImportResource::source($record))->limit(40),
                TextColumn::make('status')
                    ->badge()
                    ->formatStateUsing(fn (?ImportStatus $state): string => ucfirst($state?->value ?? 'unknown'))
                    ->color(fn (?ImportStatus $state): string => ImportResource::statusColor($state)),
                TextColumn::make('imported_rows')->label('Imported')->numeric(),
                TextColumn::make('failed_rows')
                    ->label('Failed')
                    ->numeric()
                    ->color(fn (?int $state): ?string => $state ? 'danger' : null),
            ]);
    }
}
