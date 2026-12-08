<?php

namespace App\Filament\Resources\States\RelationManagers;

use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class StateForestProductsRelationManager extends StateSectionRelationManager
{
    protected static string $relationship = 'stateForestProducts';

    protected static ?string $title = 'Forest Products';

    protected static ?string $modelLabel = 'forest product';

    protected static ?string $recordTitleAttribute = 'label';

    public static function permissionTable(): string
    {
        return 'state_forest_products';
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('label')->required()->maxLength(255)->columnSpanFull(),
        ]);
    }

    public function table(Table $table): Table
    {
        return $this->sectionTable($table)->columns([
            TextColumn::make('label'),
        ]);
    }
}
