<?php

namespace App\Filament\Resources\ActivityLogs;

use App\Filament\Concerns\UsesTablePermissions;
use App\Filament\Resources\ActivityLogs\Pages\ListActivityLogs;
use App\Filament\Resources\ActivityLogs\Pages\ViewActivityLog;
use App\Models\User;
use App\Support\ActivitySource;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\DatePicker;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\RepeatableEntry\TableColumn;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\IconPosition;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Activitylog\Models\Activity;

/**
 * The activity log, read-only: who changed what, when, and from where (ActivitySource). activity_log.see
 * (Superadmins) opens it; nobody gets activity_log.edit, so there's no create, edit or delete.
 *
 * Unlike Backpack's add-on, whose filters need Backpack Pro, the list filters by source, event, record type,
 * user and date. Each entry shows its changes as a before/after table.
 */
class ActivityLogResource extends Resource
{
    use UsesTablePermissions;

    protected static ?string $model = Activity::class;

    protected static ?string $slug = 'activity-log';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClock;

    protected static ?string $navigationLabel = 'Activity Log';

    protected static ?string $modelLabel = 'activity log entry';

    protected static ?string $pluralModelLabel = 'activity log';

    protected static ?int $navigationSort = 90;

    /**
     * Where each change came from, as a column label (ActivityStats::SOURCES has the chart labels).
     */
    public const array SOURCES = [
        ActivitySource::ADMIN => 'Admin',
        ActivitySource::PUBLIC_SUBMISSION => 'Public submission',
        ActivitySource::IMPORT => 'Import',
        ActivitySource::SYSTEM => 'Background job',
        ActivitySource::WEB => 'Public website',
    ];

    public static function sourceLabel(?string $logName): string
    {
        return self::SOURCES[$logName] ?? Str::headline((string) $logName);
    }

    /**
     * "Mill #12", from the subject's class and id, without loading it (it may be gone, or hidden by a scope).
     */
    public static function recordLabel(Activity $activity): ?string
    {
        return $activity->subject_type
            ? Str::headline(class_basename($activity->subject_type)).' #'.$activity->subject_id
            : null;
    }

    /**
     * The changed record's page in this panel, when the panel has one and it wasn't deleted.
     */
    public static function recordUrl(Activity $activity): ?string
    {
        if (! $activity->subject_type || ! $activity->subject_id || $activity->event === 'deleted') {
            return null;
        }

        $resource = Filament::getModelResource($activity->subject_type);
        if (! $resource || ! $resource::canAccess()) {
            return null;
        }

        foreach (['view', 'edit'] as $page) {
            if ($resource::hasPage($page)) {
                return $resource::getUrl($page, ['record' => $activity->subject_id]);
            }
        }

        return null;
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with('causer');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('created_at')
                    ->label('When')
                    ->dateTime('M j, Y g:i a')
                    ->sortable(),
                TextColumn::make('log_name')
                    ->label('Source')
                    ->formatStateUsing(fn (?string $state): string => self::sourceLabel($state))
                    ->badge()
                    ->color(fn (?string $state): string => match ($state) {
                        ActivitySource::ADMIN => 'primary',
                        ActivitySource::PUBLIC_SUBMISSION => 'success',
                        ActivitySource::IMPORT => 'info',
                        default => 'gray',
                    }),
                TextColumn::make('subject_type')
                    ->label('Record')
                    ->state(fn (Activity $record): ?string => self::recordLabel($record))
                    ->url(fn (Activity $record): ?string => self::recordUrl($record))
                    ->color(fn (Activity $record): ?string => self::recordUrl($record) ? 'primary' : null)
                    // not color alone: linked records get an arrow
                    ->icon(fn (Activity $record): ?Heroicon => self::recordUrl($record) ? Heroicon::OutlinedArrowTopRightOnSquare : null)
                    ->iconPosition(IconPosition::After)
                    ->placeholder('–'),
                TextColumn::make('description')
                    ->label('Change')
                    ->searchable()
                    ->wrap(),
                TextColumn::make('causer.name')
                    ->label('By')
                    ->placeholder('–'),
            ])
            ->filters([
                SelectFilter::make('log_name')
                    ->label('Source')
                    ->options(fn (): array => self::SOURCES + Activity::query()->distinct()->pluck('log_name')
                        ->filter()->reject(fn ($name) => isset(self::SOURCES[$name]))
                        ->mapWithKeys(fn ($name) => [$name => self::sourceLabel($name)])->all()),
                SelectFilter::make('event')
                    ->options(fn (): array => Activity::query()->distinct()->orderBy('event')->pluck('event')
                        ->filter()->mapWithKeys(fn ($event) => [$event => ucfirst($event)])->all()),
                SelectFilter::make('subject_type')
                    ->label('Record type')
                    ->options(fn (): array => Activity::query()->distinct()->pluck('subject_type')->filter()
                        ->mapWithKeys(fn ($type) => [$type => Str::headline(class_basename($type))])->sort()->all())
                    ->searchable(),
                SelectFilter::make('causer_id')
                    ->label('By')
                    ->options(fn (): array => User::query()
                        ->whereIn('id', DB::table('activity_log')->where('causer_type', User::class)->distinct()->select('causer_id'))
                        ->orderBy('name')->pluck('name', 'id')->all())
                    ->query(fn (Builder $query, array $data): Builder => filled($data['value'] ?? null)
                        ? $query->where('causer_type', User::class)->where('causer_id', $data['value'])
                        : $query)
                    ->searchable(),
                Filter::make('created_at')
                    ->schema([
                        DatePicker::make('from'),
                        DatePicker::make('until'),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when($data['from'] ?? null, fn (Builder $q, $date) => $q->whereDate('created_at', '>=', $date))
                        ->when($data['until'] ?? null, fn (Builder $q, $date) => $q->whereDate('created_at', '<=', $date)))
                    ->indicateUsing(fn (array $data): array => array_values(array_filter([
                        ($data['from'] ?? null) ? 'From '.$data['from'] : null,
                        ($data['until'] ?? null) ? 'Until '.$data['until'] : null,
                    ]))),
            ])
            ->recordActions([
                ViewAction::make(),
            ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()
                ->columnSpanFull()
                ->columns(3)
                ->schema([
                    TextEntry::make('description')->label('Change')->columnSpanFull(),
                    TextEntry::make('created_at')->label('When')->dateTime('M j, Y g:i:s a'),
                    TextEntry::make('log_name')->label('Source')
                        ->formatStateUsing(fn (?string $state): string => self::sourceLabel($state)),
                    TextEntry::make('causer.name')->label('By')->placeholder('Nobody (not logged in)'),
                    TextEntry::make('subject_type')->label('Record')
                        ->state(fn (Activity $record): ?string => self::recordLabel($record))
                        ->url(fn (Activity $record): ?string => self::recordUrl($record))
                        ->color(fn (Activity $record): ?string => self::recordUrl($record) ? 'primary' : null)
                    // not color alone: linked records get an arrow
                        ->icon(fn (Activity $record): ?Heroicon => self::recordUrl($record) ? Heroicon::OutlinedArrowTopRightOnSquare : null)
                        ->iconPosition(IconPosition::After)
                        ->placeholder('–'),
                    TextEntry::make('event')->formatStateUsing(fn (?string $state): string => ucfirst((string) $state))->placeholder('–'),
                ]),
            Section::make('Changes')
                ->columnSpanFull()
                ->schema([
                    RepeatableEntry::make('changes')
                        ->hiddenLabel()
                        ->state(fn (Activity $record): array => self::changeRows($record))
                        ->table([
                            TableColumn::make('Field'),
                            TableColumn::make('Before'),
                            TableColumn::make('After'),
                        ])
                        ->schema([
                            TextEntry::make('field'),
                            TextEntry::make('before')->placeholder('–'),
                            TextEntry::make('after')->placeholder('–'),
                        ]),
                ])
                ->visible(fn (Activity $record): bool => self::changeRows($record) !== []),
            Section::make('Details')
                ->description('Other information logged with this change, such as which public submission or import it came from.')
                ->columnSpanFull()
                ->schema([
                    RepeatableEntry::make('details')
                        ->hiddenLabel()
                        ->state(fn (Activity $record): array => self::detailRows($record))
                        ->table([
                            TableColumn::make('Detail'),
                            TableColumn::make('Value'),
                        ])
                        ->schema([
                            TextEntry::make('key'),
                            TextEntry::make('value'),
                        ]),
                ])
                ->visible(fn (Activity $record): bool => self::detailRows($record) !== []),
        ]);
    }

    /**
     * One row per changed field. A created record has only "after" values; a deleted one only "before".
     *
     * @return list<array{field: string, before: ?string, after: ?string}>
     */
    public static function changeRows(Activity $activity): array
    {
        $old = (array) $activity->attribute_changes?->get('old', []);
        $new = (array) $activity->attribute_changes?->get('attributes', []);

        $rows = [];
        foreach (array_unique([...array_keys($new), ...array_keys($old)]) as $field) {
            $rows[] = [
                'field' => Str::headline($field),
                'before' => self::display($old[$field] ?? null),
                'after' => self::display($new[$field] ?? null),
            ];
        }

        return $rows;
    }

    /**
     * Extra details logged with the entry (its properties, not the field changes), e.g. mill_edit_id or an import's summary.
     *
     * @return list<array{key: string, value: string}>
     */
    public static function detailRows(Activity $activity): array
    {
        $rows = [];
        foreach ($activity->properties?->all() ?? [] as $key => $value) {
            $rows[] = ['key' => Str::headline($key), 'value' => self::display($value) ?? '–'];
        }

        return $rows;
    }

    private static function display(mixed $value): ?string
    {
        return match (true) {
            $value === null, $value === '' => null,
            is_bool($value) => $value ? 'Yes' : 'No',
            is_array($value) => array_is_list($value) && ! array_filter($value, 'is_array')
                ? implode(', ', $value)
                : json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            default => (string) $value,
        };
    }

    public static function getPages(): array
    {
        return [
            'index' => ListActivityLogs::route('/'),
            'view' => ViewActivityLog::route('/{record}'),
        ];
    }
}
