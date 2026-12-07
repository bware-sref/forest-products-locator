<?php

namespace App\Filament\Resources\Counties;

use App\Filament\Concerns\ScopesToAgentState;
use App\Filament\Concerns\UsesTablePermissions;
use App\Filament\Resources\Counties\Pages\CreateCounty;
use App\Filament\Resources\Counties\Pages\EditCounty;
use App\Filament\Resources\Counties\Pages\ListCounties;
use App\Filament\Resources\Counties\Pages\ViewCounty;
use App\Models\County;
use App\Models\Scopes\ApprovedScope;
use App\Models\State;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/**
 * Counties, by state. State Agents (who don't get counties.* by default) would only see their own state's.
 *
 * Deleting a county would delete every mill in it: mills.county_id cascades on delete. So a county with any mills,
 * published or not, can't be deleted here, and there's no bulk delete.
 */
class CountyResource extends Resource
{
    use ScopesToAgentState;
    use UsesTablePermissions;

    protected static ?string $model = County::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMap;

    protected static string|UnitEnum|null $navigationGroup = 'States';

    protected static ?int $navigationSort = 2;

    protected static ?string $recordTitleAttribute = 'full_name';

    public static function getEloquentQuery(): Builder
    {
        return static::scopeToAgentState(parent::getEloquentQuery())
            ->withCount(['mills' => fn (Builder $query) => $query->withoutGlobalScope(ApprovedScope::class)]);
    }

    protected static function recordAllows(string $action, Model $record): bool
    {
        return $action !== 'delete' || ! $record->mills()->withoutGlobalScope(ApprovedScope::class)->exists();
    }

    public static function getRecordTitle(?Model $record): string
    {
        return $record?->full_name ?: ($record?->name ?? 'County');
    }

    public static function form(Schema $schema): Schema
    {
        $agentStateId = static::agentStateId();

        return $schema->components([
            Section::make()
                ->columns(2)
                ->schema([
                    TextInput::make('name')
                        ->required()
                        ->maxLength(255)
                        ->helperText('e.g., Clarke'),
                    Select::make('state_id')
                        ->label('State')
                        ->relationship('state', 'name', fn (Builder $query) => $agentStateId ? $query->whereKey($agentStateId) : $query)
                        ->default($agentStateId)
                        // a disabled field isn't submitted: the pages put the agent's state back (enforceAgentState)
                        ->disabled($agentStateId !== null)
                        ->required($agentStateId === null)
                        ->searchable()
                        ->preload(),
                    TextInput::make('type')
                        ->maxLength(255)
                        ->helperText('e.g., County or Parish'),
                    TextInput::make('full_name')
                        ->maxLength(255)
                        ->helperText('e.g., Clarke County'),
                ]),
            Section::make('Codes and location')
                ->description('From the source data set. The Statistics county map matches counties on state code + FIPS code.')
                ->columns(2)
                ->schema([
                    TextInput::make('state_code')
                        ->maxLength(255)
                        ->helperText('Two-digit state FIPS code, e.g., 13 for Georgia'),
                    TextInput::make('fips_code')
                        ->label('FIPS code')
                        ->maxLength(255)
                        ->helperText('Three-digit county FIPS code, with leading zeros'),
                    TextInput::make('county_code')->maxLength(255),
                    TextInput::make('gnis_code')->label('GNIS code')->maxLength(255),
                    TextInput::make('latitude')->numeric()->minValue(-90)->maxValue(90),
                    TextInput::make('longitude')->numeric()->minValue(-180)->maxValue(180),
                    TextInput::make('geo_shape')->maxLength(255)->columnSpanFull(),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort(fn (Builder $query) => $query->orderBy(
                State::select('name')->whereColumn('states.id', 'counties.state_id'),
            )->orderBy('counties.name'))
            ->columns([
                TextColumn::make('state.name')
                    ->label('State')
                    ->sortable(),
                TextColumn::make('name')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('type')
                    ->toggleable(),
                TextColumn::make('full_name')
                    ->searchable()
                    ->toggleable(),
                TextColumn::make('fips_code')
                    ->label('FIPS')
                    ->state(fn (County $record): ?string => $record->fips_code ? $record->state_code.$record->fips_code : null)
                    ->toggleable(),
                TextColumn::make('mills_count')
                    ->label('Mills')
                    ->tooltip('Every mill in this county, published or not')
                    ->numeric()
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('state_id')
                    ->label('State')
                    // only states that have mills, like FiltersByState
                    ->options(fn () => State::has('mills')->orderBy('name')->pluck('name', 'id'))
                    ->searchable()
                    ->hidden(static::agentStateId() !== null),
            ])
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCounties::route('/'),
            'create' => CreateCounty::route('/create'),
            'view' => ViewCounty::route('/{record}'),
            'edit' => EditCounty::route('/{record}/edit'),
        ];
    }
}
