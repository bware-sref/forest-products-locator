<?php

namespace App\Filament\Resources\States;

use App\Filament\Concerns\UsesTablePermissions;
use App\Filament\Resources\PageSeos\PageSeoResource;
use App\Filament\Resources\States\Pages\CreateState;
use App\Filament\Resources\States\Pages\EditState;
use App\Filament\Resources\States\Pages\ListStates;
use App\Filament\Resources\States\RelationManagers\StateAssistanceCategoriesRelationManager;
use App\Filament\Resources\States\RelationManagers\StateContactsRelationManager;
use App\Filament\Resources\States\RelationManagers\StateForestProductsRelationManager;
use App\Filament\Resources\States\RelationManagers\StateForestTypesRelationManager;
use App\Filament\Resources\States\RelationManagers\StateSectionRelationManager;
use App\Models\Scopes\ApprovedScope;
use App\Models\State;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Fieldset;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Livewire;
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
use Illuminate\Support\Str;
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

    /**
     * The state page sections on this screen: relation => its table (for "{table}.edit") and its image columns,
     * whose old files are deleted when replaced (EditState).
     */
    public const array SECTIONS = [
        'statePage' => ['table' => 'state_pages', 'images' => ['hero_img_dt', 'seo_image']],
        'stateForestOverview' => ['table' => 'state_forest_overviews', 'images' => ['image']],
        'stateEconomicImpact' => ['table' => 'state_economic_impacts', 'images' => []],
        'stateForestryAgency' => ['table' => 'state_forestry_agencies', 'images' => []],
    ];

    public static function canEditSection(string $relation): bool
    {
        return (bool) auth()->user()?->can(static::SECTIONS[$relation]['table'].'.edit');
    }

    /**
     * Any page section, the tabs' or the relation managers': what lets State Agents (no states.* permission) in.
     */
    public static function canEditPages(): bool
    {
        $user = auth()->user();
        $tables = [
            ...array_column(static::SECTIONS, 'table'),
            ...array_map(fn (string $manager): string => $manager::permissionTable(), static::getRelations()),
        ];

        return (bool) $user && collect($tables)->contains(fn (string $table): bool => $user->can("{$table}.edit"));
    }

    /**
     * A tab's fields, saved to its one-per-state relation. The record is created only once something is
     * filled in, and the condition is never false for an existing one: that makes Filament delete it.
     */
    protected static function sectionGroup(string $relation, array $schema): Group
    {
        return Group::make()
            ->relationship($relation, condition: fn (?State $record, Group $component): bool => (bool) $record?->{$relation}()->exists()
                || collect($component->getChildSchema()->getRawState())->contains(static::hasContent(...)))
            ->columns(2)
            ->schema($schema);
    }

    protected static function imageUpload(string $name, string $label): FileUpload
    {
        return FileUpload::make($name)
            ->label($label)
            ->image()
            ->disk('public')
            ->visibility('public')
            ->maxSize(5120)
            ->columnSpanFull();
    }

    /**
     * The stat label/value pairs (stat_1_label, stat_1_value, ...) some sections have.
     */
    protected static function statPairs(int $count): Fieldset
    {
        return Fieldset::make('Stats')
            ->columns(2)
            ->columnSpanFull()
            ->schema(collect(range(1, $count))->flatMap(fn (int $i): array => [
                TextInput::make("stat_{$i}_label")->label("Stat {$i} label")->maxLength(255),
                TextInput::make("stat_{$i}_value")->label("Stat {$i} value")->maxLength(255),
            ])->all());
    }

    protected static function richEditor(string $name, string $label): RichEditor
    {
        return RichEditor::make($name)
            ->label($label)
            ->toolbarButtons([['bold', 'italic', 'link'], ['bulletList', 'orderedList'], ['undo', 'redo']])
            ->columnSpanFull();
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

    /**
     * Tabs in the order the sections appear on the public state page, each with its many-per-state lists
     * (relation managers) in place, then the state's own settings. The create page only has the settings.
     * The lists work because the edit page's form has no <form> wrapper (EditState): their modals can't nest in one.
     */
    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Tabs::make('Sections')
                ->persistTabInQueryString()
                ->columnSpanFull()
                ->tabs([
                    Tab::make('Hero')
                        ->hiddenOn('create')
                        ->visible(fn () => static::canEditSection('statePage'))
                        ->schema([
                            static::sectionGroup('statePage', [
                                TextInput::make('hero_headline')->label('Hero headline')->maxLength(255)->columnSpanFull(),
                                static::imageUpload('hero_img_dt', 'Hero image'),
                                static::richEditor('hero_copy', 'Hero copy'),
                            ]),
                        ]),
                    Tab::make('Contacts')
                        ->hiddenOn('create')
                        ->visible(fn (?State $record) => static::canEditSection('statePage') || static::canSeeList(StateContactsRelationManager::class, $record))
                        ->schema([
                            // the same state page record as the Hero tab: Filament saves both groups together
                            static::sectionGroup('statePage', [
                                TextInput::make('contacts_headline')->label('Contacts headline')->maxLength(255)->columnSpanFull(),
                                Textarea::make('contacts_copy')->label('Contacts copy')->rows(4)->columnSpanFull(),
                            ])->visible(fn () => static::canEditSection('statePage')),
                            static::sectionList(StateContactsRelationManager::class),
                        ]),
                    Tab::make('Forest Overview')
                        ->hiddenOn('create')
                        ->visible(fn (?State $record) => static::canEditSection('stateForestOverview')
                            || static::canSeeList(StateForestTypesRelationManager::class, $record)
                            || static::canSeeList(StateForestProductsRelationManager::class, $record))
                        ->schema([
                            static::sectionGroup('stateForestOverview', [
                                TextInput::make('headline')->maxLength(255)->columnSpanFull(),
                                static::richEditor('body', 'Body'),
                                static::imageUpload('image', 'Image'),
                                static::statPairs(4),
                            ])->visible(fn () => static::canEditSection('stateForestOverview')),
                            static::sectionList(StateForestTypesRelationManager::class),
                            static::sectionList(StateForestProductsRelationManager::class),
                        ]),
                    Tab::make('Economic Impact')
                        ->hiddenOn('create')
                        ->visible(fn () => static::canEditSection('stateEconomicImpact'))
                        ->schema([
                            static::sectionGroup('stateEconomicImpact', [
                                TextInput::make('headline')->maxLength(255)->columnSpanFull(),
                                static::statPairs(3),
                            ]),
                        ]),
                    Tab::make('Forestry Agency')
                        ->hiddenOn('create')
                        ->visible(fn (?State $record) => static::canEditSection('stateForestryAgency')
                            || static::canSeeList(StateAssistanceCategoriesRelationManager::class, $record))
                        ->schema([
                            static::sectionGroup('stateForestryAgency', [
                                TextInput::make('headline')->label('Agency name / headline')->maxLength(255)->columnSpanFull(),
                                static::richEditor('body', 'Body'),
                                Fieldset::make('Calls to action')
                                    ->columns(2)
                                    ->columnSpanFull()
                                    ->schema(collect(range(1, 2))->flatMap(fn (int $i): array => [
                                        TextInput::make("cta_{$i}_label")->label("CTA {$i} label")->maxLength(255),
                                        TextInput::make("cta_{$i}_url")->label("CTA {$i} URL")->maxLength(255),
                                    ])->all()),
                                Fieldset::make('Available assistance')
                                    ->columns(1)
                                    ->columnSpanFull()
                                    ->schema([
                                        TextInput::make('assistance_headline')->label('Assistance headline')->maxLength(255),
                                        Textarea::make('assistance_copy')->label('Assistance copy')->rows(4),
                                    ]),
                            ])->visible(fn () => static::canEditSection('stateForestryAgency')),
                            static::sectionList(StateAssistanceCategoriesRelationManager::class),
                        ]),
                    Tab::make('SEO')
                        ->hiddenOn('create')
                        ->visible(fn () => static::canEditSection('statePage'))
                        ->schema([
                            // the state page record again: saved with the Hero and Contacts tabs' fields
                            static::sectionGroup('statePage', [
                                TextInput::make('seo_title')
                                    ->label('Title override')
                                    ->maxLength(255)
                                    ->placeholder(fn (EditState $livewire): string => $livewire->getRecord()->name.' Forest Products')
                                    ->helperText('The page title in browser tabs and search results. Leave blank for the default shown.'),
                                Textarea::make('seo_description')
                                    ->label('Description override')
                                    ->rows(3)
                                    ->helperText('Leave blank to use the start of the hero copy. Search results usually show about 155 characters.'),
                                PageSeoResource::shareImageUpload('seo_image')
                                    ->helperText('Shown when the page is shared on social media. Leave blank to use the site logo.'),
                            ]),
                        ]),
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
                ]),
        ]);
    }

    /**
     * @param  class-string<StateSectionRelationManager>  $manager
     */
    protected static function canSeeList(string $manager, ?State $record): bool
    {
        return $record?->exists && $manager::canViewForRecord($record, EditState::class);
    }

    /**
     * A many-per-state list (relation manager) in its tab, on the edit page only.
     *
     * @param  class-string<StateSectionRelationManager>  $manager
     */
    protected static function sectionList(string $manager): Livewire
    {
        return Livewire::make($manager, fn (State $record): array => ['ownerRecord' => $record, 'pageClass' => EditState::class])
            ->key(Str::kebab(class_basename($manager)))
            ->visible(fn (?State $record): bool => static::canSeeList($manager, $record))
            ->columnSpanFull();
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

    public static function getRelations(): array
    {
        return [
            StateContactsRelationManager::class,
            StateForestTypesRelationManager::class,
            StateForestProductsRelationManager::class,
            StateAssistanceCategoriesRelationManager::class,
        ];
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
