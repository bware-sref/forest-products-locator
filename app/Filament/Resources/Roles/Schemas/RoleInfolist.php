<?php

namespace App\Filament\Resources\Roles\Schemas;

use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Schema;

class RoleInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                TextEntry::make('name'),
                TextEntry::make('permissions.name')->label('Permissions')->badge()->placeholder('None'),
                TextEntry::make('users.name')->label('Users')->badge()->color('gray')->placeholder('None'),
            ]);
    }
}
