<?php

namespace App\Filament\Resources\Users\Schemas;

use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Schema;

class UserInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                TextEntry::make('name'),
                TextEntry::make('email'),
                TextEntry::make('roles.name')->label('Role')->badge()->placeholder('No role'),
                TextEntry::make('state.name')->label('State')->placeholder('—'),
                TextEntry::make('permissions.name')->label('Extra permissions')->badge()->color('gray')->placeholder('None')->columnSpanFull(),
                TextEntry::make('created_at')->dateTime(),
                TextEntry::make('updated_at')->dateTime(),
            ]);
    }
}
