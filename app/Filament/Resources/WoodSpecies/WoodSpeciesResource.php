<?php

namespace App\Filament\Resources\WoodSpecies;

use App\Filament\Concerns\SharedAcrossStates;
use App\Filament\Resources\WoodSpecies\Pages\ManageWoodSpecies;
use App\Models\Scopes\ApprovedScope;
use App\Models\Scopes\OrderByName;
use App\Models\WoodSpecies;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use UnitEnum;

/**
 * Wood species: a shared list every state's mills pick from. One list page; create and edit open in modals.
 *
 * State Agents may add one but not edit or delete any (SharedAcrossStates), as in Backpack.
 * Deleting one removes it from every mill that has it (the pivot cascades), so the delete dialog says how many.
 */
class WoodSpeciesResource extends Resource
{
    use SharedAcrossStates;

    protected static ?string $model = WoodSpecies::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSquare3Stack3d;

    protected static string|UnitEnum|null $navigationGroup = 'Mills';

    protected static ?int $navigationSort = 3;

    protected static ?string $modelLabel = 'wood species';

    protected static ?string $pluralModelLabel = 'wood species';

    protected static ?string $recordTitleAttribute = 'name';

    /**
     * OrderByName would override whatever column the table is sorted by. mills_count counts every mill with this
     * wood species, published or not (Mill's ApprovedScope would hide the rest), since a delete affects them all.
     */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->withoutGlobalScope(OrderByName::class)
            ->withCount(['mills' => fn (Builder $query) => $query->withoutGlobalScope(ApprovedScope::class)]);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')
                ->required()
                ->minLength(3)
                ->maxLength(255)
                ->unique(ignoreRecord: true)
                ->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('mills_count')
                    ->label('Mills')
                    ->tooltip('Every mill with this wood species, published or not')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('updated_at')
                    ->label('Last changed')
                    ->date()
                    ->sortable()
                    ->toggleable(),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()
                    ->modalDescription(fn (WoodSpecies $record): string => $record->mills_count
                        ? 'This removes it from '.number_format($record->mills_count).' '.Str::plural('mill', $record->mills_count).'. Their other details stay.'
                        : 'No mills have it.'),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageWoodSpecies::route('/'),
        ];
    }
}
