<?php

namespace App\Filament\Resources\Permissions\Schemas;

use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;
use Illuminate\Validation\Rules\Unique;

/**
 * permissionmanager's permission form: just a name, e.g. "faqs.edit" ({table}.see / {table}.edit).
 */
class PermissionForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->required()
                    ->maxLength(255)
                    ->helperText('Screen access uses "{table}.see" (view) and "{table}.edit" (everything), e.g. "faqs.edit".')
                    ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule) => $rule->where('guard_name', 'web')),
            ]);
    }
}
