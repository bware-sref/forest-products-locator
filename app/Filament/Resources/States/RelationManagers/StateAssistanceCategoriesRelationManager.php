<?php

namespace App\Filament\Resources\States\RelationManagers;

use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Assistance categories, each with its links edited inline (a repeater) instead of on a separate screen.
 * Deleting a category deletes its links (state_assistance_links cascades on delete).
 */
class StateAssistanceCategoriesRelationManager extends StateSectionRelationManager
{
    protected static string $relationship = 'stateAssistanceCategories';

    protected static ?string $title = 'Assistance Categories';

    protected static ?string $modelLabel = 'assistance category';

    protected static ?string $pluralModelLabel = 'assistance categories';

    protected static ?string $recordTitleAttribute = 'title';

    public static function permissionTable(): string
    {
        return 'state_assistance_categories';
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('title')->required()->maxLength(255)->columnSpanFull(),
            Textarea::make('description')->rows(3)->columnSpanFull(),
            Repeater::make('links')
                ->relationship()
                ->orderColumn('sort_weight')
                ->reorderableWithButtons()
                ->collapsible()
                ->itemLabel(fn (array $state): ?string => $state['label'] ?? null)
                ->addActionLabel('Add link')
                ->defaultItems(0)
                // its own permission, as in Backpack; every role that has one has both
                ->disabled(fn (): bool => ! auth()->user()?->can('state_assistance_links.edit'))
                ->columns(2)
                ->columnSpanFull()
                ->schema([
                    TextInput::make('label')->required()->maxLength(255),
                    TextInput::make('url')->label('URL')->required()->maxLength(255),
                    Textarea::make('description')->rows(2)->columnSpanFull(),
                ]),
        ]);
    }

    public function table(Table $table): Table
    {
        return $this->sectionTable($table)
            ->modifyQueryUsing(fn (Builder $query) => $query->withCount('links'))
            ->columns([
                TextColumn::make('title'),
                TextColumn::make('description')->limit(80)->wrap(),
                TextColumn::make('links_count')->label('Links')->numeric(),
            ]);
    }
}
