<?php

namespace App\Filament\Resources\Roles\Schemas;

use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rules\Unique;

/**
 * permissionmanager's role form: a name and the role's permissions.
 * New roles get Spatie's default guard (web), like every existing role.
 */
class RoleForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                TextInput::make('name')
                    ->required()
                    ->maxLength(255)
                    ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule) => $rule->where('guard_name', 'web')),
                CheckboxList::make('permissions')
                    ->relationship('permissions', 'name', modifyQueryUsing: fn (Builder $query) => $query->orderBy('name'))
                    ->columns(3)
                    ->searchable()
                    ->bulkToggleable(),
            ]);
    }
}
