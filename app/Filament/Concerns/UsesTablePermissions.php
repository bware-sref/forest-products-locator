<?php

namespace App\Filament\Concerns;

use BackedEnum;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/**
 * Filament counterpart of App\Traits\CrudPermissionTrait:
 *  - "{table}.see"  grants list + view
 *  - "{table}.edit" grants everything: create, edit, delete, bulk delete, reorder, ...
 *
 * Overrides Resource::getAuthorizationResponse(), the one method every Filament check goes through: the
 * can*() methods, page access, and the actions (delete, bulk delete and reorder call it directly, without
 * consulting can*() overrides; overriding only can*() left those open to "see" users).
 * Unknown actions are denied.
 *
 * Resources with per-record rules (only Superadmins edit other users, ...) override recordAllows().
 *
 * Uses auth()->user(): the Filament panel runs on the `web` guard, where the Spatie permissions live.
 */
trait UsesTablePermissions
{
    private const array SEE_ACTIONS = ['viewAny', 'view'];

    private const array EDIT_ACTIONS = [
        'create', 'update', 'delete', 'deleteAny', 'reorder', 'replicate',
        'forceDelete', 'forceDeleteAny', 'restore', 'restoreAny',
    ];

    public static function getAuthorizationResponse(string|UnitEnum $action, ?Model $record = null): Response
    {
        $action = match (true) {
            $action instanceof BackedEnum => (string) $action->value,
            $action instanceof UnitEnum => $action->name,
            default => $action,
        };

        $allowed = match (true) {
            \in_array($action, self::SEE_ACTIONS, true) => static::userCan('see') || static::userCan('edit'),
            \in_array($action, self::EDIT_ACTIONS, true) => static::userCan('edit'),
            default => false,
        };

        if ($allowed && $record !== null) {
            $allowed = static::recordAllows($action, $record);
        }

        return $allowed ? Response::allow() : Response::deny();
    }

    /**
     * Per-record rules on top of the table permission. Only called for actions the permission allows.
     */
    protected static function recordAllows(string $action, Model $record): bool
    {
        return true;
    }

    protected static function permissionTable(): string
    {
        return (new (static::getModel()))->getTable();
    }

    protected static function userCan(string $level): bool
    {
        return (bool) auth()->user()?->can(static::permissionTable().".{$level}");
    }
}
