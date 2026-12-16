<?php

namespace App\Filament\Resources\QueueJobs;

use App\Filament\Concerns\UsesTablePermissions;
use App\Filament\Resources\QueueJobs\Pages\ListQueueJobs;
use App\Models\QueueJob;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Jobs waiting on the queue, or running right now. queue.see opens it; queue.edit (Superadmins) can delete a job
 * that is stuck, which stops it from ever running.
 */
class QueueJobResource extends Resource
{
    use UsesTablePermissions;

    protected static ?string $model = QueueJob::class;

    protected static ?string $slug = 'queue/pending';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedQueueList;

    protected static string|UnitEnum|null $navigationGroup = 'Queue';

    protected static ?string $navigationLabel = 'Pending Jobs';

    protected static ?string $modelLabel = 'pending job';

    protected static ?int $navigationSort = 1;

    protected static function permissionTable(): string
    {
        return 'queue';
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        $count = QueueJob::count();

        return $count > 0 ? (string) $count : null;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id')
            ->poll('15s')
            ->columns([
                TextColumn::make('id')->label('ID')->sortable(),
                TextColumn::make('payload')
                    ->label('Job')
                    ->state(fn (QueueJob $record): string => $record->job_name),
                TextColumn::make('queue')->badge()->color('gray')->sortable(),
                TextColumn::make('status')
                    ->state(fn (QueueJob $record): string => $record->status())
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'Running' => 'info',
                        'Waiting to retry' => 'warning',
                        default => 'gray',
                    }),
                TextColumn::make('attempts')->sortable(),
                TextColumn::make('created_at')
                    ->label('Queued')
                    ->state(fn (QueueJob $record) => $record->createdAtTime())
                    ->dateTime('M j, Y g:i:s a')
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('queue')
                    ->options(fn (): array => QueueJob::query()->distinct()->orderBy('queue')->pluck('queue', 'queue')->all()),
            ])
            ->recordActions([
                DeleteAction::make()
                    ->modalDescription('The job will never run. Only do this for a job that is stuck.'),
            ])
            ->toolbarActions([
                DeleteBulkAction::make(),
            ])
            ->emptyStateHeading('The queue is empty')
            ->emptyStateDescription('Nothing is waiting to run.');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListQueueJobs::route('/'),
        ];
    }
}
