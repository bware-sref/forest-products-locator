<?php

namespace App\Filament\Resources\States\RelationManagers;

use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class StateContactsRelationManager extends StateSectionRelationManager
{
    protected static string $relationship = 'stateContacts';

    protected static ?string $title = 'Contacts';

    protected static ?string $modelLabel = 'contact';

    protected static ?string $recordTitleAttribute = 'name';

    public static function permissionTable(): string
    {
        return 'state_contacts';
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                TextInput::make('name')->maxLength(255),
                TextInput::make('email')->email()->maxLength(255),
                Textarea::make('title')->rows(2)->columnSpanFull(),
                Textarea::make('address')->rows(3)->columnSpanFull(),
                TextInput::make('phone')->tel()->maxLength(255),
                TextInput::make('phone_label')->label('Phone label')->maxLength(255)->helperText('e.g., Office'),
                TextInput::make('phone_2')->label('Phone 2')->tel()->maxLength(255),
                TextInput::make('phone_2_label')->label('Phone 2 label')->maxLength(255)->helperText('e.g., Cell'),
            ]);
    }

    public function table(Table $table): Table
    {
        return $this->sectionTable($table)->columns([
            TextColumn::make('name'),
            TextColumn::make('title')->limit(60)->wrap(),
            TextColumn::make('phone'),
            TextColumn::make('email'),
        ]);
    }
}
