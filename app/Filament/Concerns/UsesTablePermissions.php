<?php

namespace App\Filament\Concerns;

use Illuminate\Database\Eloquent\Model;

/**
 * Filament counterpart of App\Traits\CrudPermissionTrait:
 *  - "{table}.see"  grants list + view
 *  - "{table}.edit" grants list + view + create + edit + delete
 *
 * Uses auth()->user() directly: the Filament panel runs on the `web` guard,
 * which is where the Spatie roles/permissions are registered.
 */
trait UsesTablePermissions
{
    protected static function permissionTable(): string
    {
        return (new (static::getModel()))->getTable();
    }

    protected static function userCan(string $level): bool
    {
        return (bool) auth()->user()?->can(static::permissionTable().".{$level}");
    }

    protected static function canSee(): bool
    {
        return static::userCan('see') || static::userCan('edit');
    }

    public static function canViewAny(): bool
    {
        return static::canSee();
    }

    public static function canView(Model $record): bool
    {
        return static::canSee();
    }

    public static function canCreate(): bool
    {
        return static::userCan('edit');
    }

    public static function canEdit(Model $record): bool
    {
        return static::userCan('edit');
    }

    public static function canDelete(Model $record): bool
    {
        return static::userCan('edit');
    }

    public static function canDeleteAny(): bool
    {
        return static::userCan('edit');
    }
}
