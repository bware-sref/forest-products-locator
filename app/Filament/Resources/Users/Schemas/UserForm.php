<?php

namespace App\Filament\Resources\Users\Schemas;

use App\Enums\UserRoles;
use App\Filament\Resources\Users\UserResource;
use App\Models\User;
use App\Rules\KeepsLastSuperadmin;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;
use Spatie\Permission\Models\Role;

/**
 * Backpack's user form (permissionmanager's addUserFields() + UserCrudController, StoreUserRequest,
 * UpdateUserRequest, ValidatesUserRoles, user.js), with one change: Role is a single choice instead of a
 * checklist, so "one role per user" is the field itself rather than JavaScript disabling the other checkboxes.
 *
 * role_id isn't a column: the create/edit pages take it out of the form data and syncRoles() with it.
 */
class UserForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make('Account')
                    ->columns(2)
                    ->schema([
                        TextInput::make('name')
                            ->required()
                            ->maxLength(255),
                        TextInput::make('email')
                            ->email()
                            ->required()
                            ->maxLength(255)
                            ->unique(ignoreRecord: true),
                        TextInput::make('password')
                            ->password()
                            ->revealable()
                            ->autocomplete('new-password')
                            ->required(fn (string $operation): bool => $operation === 'create')
                            ->confirmed()
                            // blank on edit means "keep the current password"; the model's 'hashed' cast hashes it
                            ->dehydrated(fn (?string $state): bool => filled($state))
                            ->helperText(fn (string $operation): ?string => $operation === 'edit' ? 'Leave blank to keep the current password.' : null),
                        TextInput::make('password_confirmation')
                            ->label('Confirm password')
                            ->password()
                            ->revealable()
                            ->autocomplete('new-password')
                            ->required(fn (Get $get): bool => filled($get('password')))
                            ->dehydrated(false),
                    ]),

                Section::make('Role & Access')
                    ->visible(fn (): bool => UserResource::canEditAccess())
                    ->schema([
                        Select::make('role_id')
                            ->label('Role')
                            ->options(fn () => Role::query()->orderBy('name')->pluck('name', 'id'))
                            ->placeholder('No role')
                            ->live()
                            ->afterStateHydrated(fn (Select $component, ?User $record) => $component->state($record?->roles->first()?->getKey()))
                            // unticking the last Superadmin's role, or picking another one, is refused
                            ->rule(fn (?User $record) => new KeepsLastSuperadmin($record, true)),

                        Text::make(fn (Get $get): string => self::rolePermissionsText($get('role_id')))
                            ->visible(fn (Get $get): bool => filled($get('role_id'))),

                        // State Agents only; the pages clear state_id for any other role
                        Select::make('state_id')
                            ->label('State')
                            ->relationship('state', 'name', modifyQueryUsing: fn (Builder $query) => $query->has('mills')->orderBy('name'))
                            ->searchable()
                            ->preload()
                            ->visible(fn (Get $get): bool => self::isAgentRole($get('role_id')))
                            ->required(fn (Get $get): bool => self::isAgentRole($get('role_id')))
                            ->validationMessages(['required' => 'State is required for users having the "'.UserRoles::AGENT->value.'" role.']),

                        CheckboxList::make('permissions')
                            ->label('Extra permissions')
                            ->helperText('On top of what the role grants.')
                            ->relationship('permissions', 'name', modifyQueryUsing: fn (Builder $query) => $query->orderBy('name'))
                            ->columns(3)
                            ->searchable()
                            ->bulkToggleable(),
                    ]),
            ]);
    }

    public static function agentRoleId(): ?int
    {
        $id = Role::query()->where('name', UserRoles::AGENT->value)->value('id');

        return $id !== null ? (int) $id : null;
    }

    public static function isAgentRole(mixed $roleId): bool
    {
        return filled($roleId) && (int) $roleId === self::agentRoleId();
    }

    private static function rolePermissionsText(mixed $roleId): string
    {
        $permissions = filled($roleId)
            ? Role::query()->find($roleId)?->permissions()->orderBy('name')->pluck('name')
            : null;

        return $permissions?->isNotEmpty()
            ? 'This role grants: '.$permissions->implode(', ')
            : 'This role grants no permissions of its own.';
    }
}
