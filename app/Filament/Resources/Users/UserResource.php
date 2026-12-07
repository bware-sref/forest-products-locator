<?php

namespace App\Filament\Resources\Users;

use App\Filament\Concerns\UsesTablePermissions;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Filament\Resources\Users\Pages\ViewUser;
use App\Filament\Resources\Users\Schemas\UserForm;
use App\Filament\Resources\Users\Schemas\UserInfolist;
use App\Filament\Resources\Users\Tables\UsersTable;
use App\Models\User;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class UserResource extends Resource
{
    use UsesTablePermissions {
        getAuthorizationResponse as tablePermissionResponse;
    }

    protected static ?string $model = User::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static string|UnitEnum|null $navigationGroup = 'Users & Access';

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'name';

    /**
     * No bulk delete: deleting is a per-user decision (recordAllows()).
     */
    public static function getAuthorizationResponse(string|UnitEnum $action, ?Model $record = null): Response
    {
        if ($action === 'deleteAny') {
            return Response::deny();
        }

        return static::tablePermissionResponse($action, $record);
    }

    /**
     * Only Superadmins may edit or delete other users; everyone else (even with users.edit) only themselves.
     * Same rule as UserCrudController::restrictToOwnRecordUnlessSuper().
     * The last Superadmin can't be deleted (UserCrudController::destroy(), KeepsLastSuperadmin).
     */
    protected static function recordAllows(string $action, Model $record): bool
    {
        if (! \in_array($action, ['update', 'delete'], true)) {
            return true;
        }

        $user = auth()->user();
        $selfOrSuperadmin = $user !== null && ($user->isSuper() || $user->is($record));

        return $selfOrSuperadmin && ! ($action === 'delete' && $record->isLastSuperadmin());
    }

    /**
     * Whether the logged-in user may change roles and permissions. Backpack's user form only shows the
     * roles/permissions checklist (and the State field) to users with both.
     */
    public static function canEditAccess(): bool
    {
        return (bool) auth()->user()?->can(['roles.edit', 'permissions.edit']);
    }

    public static function form(Schema $schema): Schema
    {
        return UserForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return UserInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return UsersTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListUsers::route('/'),
            'create' => CreateUser::route('/create'),
            'view' => ViewUser::route('/{record}'),
            'edit' => EditUser::route('/{record}/edit'),
        ];
    }
}
