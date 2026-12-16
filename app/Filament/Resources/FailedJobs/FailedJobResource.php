<?php

namespace App\Filament\Resources\FailedJobs;

use App\Filament\Concerns\UsesTablePermissions;
use App\Filament\Resources\FailedJobs\Pages\ListFailedJobs;
use App\Models\FailedJob;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Artisan;
use UnitEnum;

/**
 * Jobs that ran out of attempts, with the error. queue.see lists them and shows the full error; queue.edit
 * (Superadmins) can retry them (puts them back on their queue) or delete them.
 */
class FailedJobResource extends Resource
{
    use UsesTablePermissions;

    protected static ?string $model = FailedJob::class;

    protected static ?string $slug = 'queue/failed';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedExclamationTriangle;

    protected static string|UnitEnum|null $navigationGroup = 'Queue';

    protected static ?string $navigationLabel = 'Failed Jobs';

    protected static ?string $modelLabel = 'failed job';

    protected static ?int $navigationSort = 2;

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
        $count = FailedJob::count();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
    }

    /**
     * Puts failed jobs back on their queue and removes them from this list (queue:retry does both).
     */
    public static function retry(FailedJob ...$jobs): void
    {
        foreach ($jobs as $job) {
            Artisan::call('queue:retry', ['id' => [$job->uuid]]);
        }

        Notification::make()
            ->title(count($jobs) === 1 ? 'Job queued to run again' : count($jobs).' jobs queued to run again')
            ->success()
            ->send();
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('failed_at', 'desc')
            ->poll('15s')
            ->columns([
                TextColumn::make('failed_at')->label('Failed')->dateTime('M j, Y g:i:s a')->sortable(),
                TextColumn::make('payload')
                    ->label('Job')
                    ->state(fn (FailedJob $record): string => $record->job_name),
                TextColumn::make('queue')->badge()->color('gray')->sortable(),
                TextColumn::make('exception')
                    ->label('Error')
                    ->state(fn (FailedJob $record): string => $record->error)
                    ->limit(120)
                    ->tooltip(fn (FailedJob $record): string => $record->error)
                    ->wrap()
                    ->searchable(),
            ])
            ->filters([
                SelectFilter::make('queue')
                    ->options(fn (): array => FailedJob::query()->distinct()->orderBy('queue')->pluck('queue', 'queue')->all()),
            ])
            ->recordActions([
                ViewAction::make(),
                Action::make('retry')
                    ->icon(Heroicon::OutlinedArrowPath)
                    ->requiresConfirmation()
                    ->modalDescription('The job goes back on its queue and runs again.')
                    ->visible(fn (): bool => static::canEdit(new FailedJob))
                    ->action(fn (FailedJob $record) => static::retry($record)),
                DeleteAction::make(),
            ])
            ->toolbarActions([
                BulkAction::make('retry')
                    ->label('Retry selected')
                    ->icon(Heroicon::OutlinedArrowPath)
                    ->requiresConfirmation()
                    ->visible(fn (): bool => static::canEdit(new FailedJob))
                    ->action(fn (Collection $records) => static::retry(...$records->all()))
                    ->deselectRecordsAfterCompletion(),
                DeleteBulkAction::make(),
            ])
            ->emptyStateHeading('No failed jobs')
            ->emptyStateDescription('Every job that ran has succeeded.');
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            TextEntry::make('job_name')->label('Job'),
            TextEntry::make('failed_at')->label('Failed')->dateTime('M j, Y g:i:s a'),
            TextEntry::make('queue')->badge()->color('gray'),
            TextEntry::make('uuid')->label('UUID')->copyable(),
            TextEntry::make('exception')
                ->label('Error and stack trace')
                ->columnSpanFull()
                ->fontFamily('mono')
                ->extraAttributes(['class' => 'whitespace-pre-wrap break-words']),
        ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListFailedJobs::route('/'),
        ];
    }
}
