<?php

namespace App\Filament\Resources\States;

use App\Filament\Concerns\UsesTablePermissions;
use App\Filament\Resources\States\Pages\CreateState;
use App\Filament\Resources\States\Pages\EditState;
use App\Filament\Resources\States\Pages\ListStates;
use App\Models\Scopes\ApprovedScope;
use App\Models\State;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/**
 * One screen per state: the state's own fields, plus its state page sections as tabs
 * (replaces Backpack's States CRUD, State Hub and the per-section CRUDs, one section at a time).
 *
 * Access:
 *  - states.see / states.edit: as usual (list, view / everything).
 *  - state_pages.edit without states.*: State Agents. They list and edit their own state only,
 *    can't create or delete states, and its own fields are read-only for them; the page tabs are theirs.
 */
class StateResource extends Resource
{
    use UsesTablePermissions {
        getAuthorizationResponse as tablePermissionResponse;
    }

    protected static ?string $model = State::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedGlobeAmericas;

    protected static string|UnitEnum|null $navigationGroup = 'States';

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'name';

    public static function getAuthorizationResponse(string|UnitEnum $action, ?Model $record = null): Response
    {
        $response = static::tablePermissionResponse($action, $record);

        if ($response->denied() && static::canEditPages() && \in_array($action, ['viewAny', 'view', 'update'], true)) {
            return ($record === null || static::agentStateId() === null || $record->getKey() === static::agentStateId())
                ? Response::allow()
                : Response::deny();
        }

        return $response;
    }

    public static function canEditPages(): bool
    {
        return (bool) auth()->user()?->can('state_pages.edit');
    }

    public static function canEditStateFields(): bool
    {
        return (bool) auth()->user()?->can('states.edit');
    }

    /**
     * The State Agent's state, or null when the user isn't limited to one.
     */
    public static function agentStateId(): ?int
    {
        $user = auth()->user();

        return $user?->isStateAgent() ? (int) $user->state_id : null;
    }

    /**
     * A form value someone actually entered. An untouched rich editor holds an empty TipTap document,
     * and an untouched upload an empty array.
     */
    protected static function hasContent(mixed $value): bool
    {
        if (\is_array($value) && ($value['type'] ?? null) === 'doc') {
            return str_contains(json_encode($value), '"text":');
        }

        return filled(\is_string($value) ? trim(strip_tags($value)) : $value);
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery()
            ->withCount(['mills' => fn (Builder $query) => $query->withoutGlobalScope(ApprovedScope::class)]);

        if (($stateId = static::agentStateId()) !== null) {
            $query->whereKey($stateId);
        }

        return $query;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Tabs::make('Sections')
                ->persistTabInQueryString()
                ->columnSpanFull()
                ->tabs([
                    Tab::make('State')
                        ->columns(2)
                        ->disabled(fn () => ! static::canEditStateFields())
                        ->schema([
                            TextInput::make('name')->required()->maxLength(255),
                            TextInput::make('abbreviation')->required()->maxLength(2)->helperText('e.g., GA'),
                            TextInput::make('slug')->maxLength(255)->helperText('Used in the public URL, e.g., georgia'),
                            TextInput::make('latitude')->numeric()->minValue(-90)->maxValue(90),
                            TextInput::make('longitude')->numeric()->minValue(-180)->maxValue(180),
                            Textarea::make('resource_summary')->label('Summary')->rows(3)->columnSpanFull(),
                        ]),
                    Tab::make('Hero / Page Content')
                        ->visible(fn () => static::canEditPages())
                        ->schema([
                            Group::make()
                                // Create a page only once something is filled in. Never false for an existing page:
                                // a false condition makes Filament delete the related record.
                                ->relationship('statePage', condition: fn (?State $record, Group $component): bool => (bool) $record?->statePage()->exists()
                                    || collect($component->getChildSchema()->getRawState())->contains(static::hasContent(...)))
                                ->columns(2)
                                ->schema([
                                    TextInput::make('hero_headline')->label('Hero headline')->maxLength(255)->columnSpanFull(),
                                    FileUpload::make('hero_img_dt')
                                        ->label('Hero image')
                                        ->image()
                                        ->disk('public')
                                        ->visibility('public')
                                        ->maxSize(5120)
                                        ->columnSpanFull(),
                                    RichEditor::make('hero_copy')
                                        ->label('Hero copy')
                                        ->toolbarButtons([['bold', 'italic', 'link'], ['bulletList', 'orderedList'], ['undo', 'redo']])
                                        ->columnSpanFull(),
                                    TextInput::make('contacts_headline')->label('Contacts headline')->maxLength(255)->columnSpanFull(),
                                    Textarea::make('contacts_copy')->label('Contacts copy')->rows(4)->columnSpanFull(),
                                ]),
                        ]),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->searchable()->sortable(),
                TextColumn::make('mills_count')
                    ->label('Mills')
                    ->tooltip('Every mill in this state, published or not')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('resource_summary')->label('Summary')->limit(80)->wrap(),
            ])
            ->filters([
                Filter::make('has_mills')
                    ->label('Only states with mills')
                    ->query(fn (Builder $query) => $query->has('mills'))
                    ->default(),
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListStates::route('/'),
            'create' => CreateState::route('/create'),
            'edit' => EditState::route('/{record}/edit'),
        ];
    }
}
