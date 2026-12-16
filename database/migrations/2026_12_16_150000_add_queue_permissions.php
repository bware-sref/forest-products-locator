<?php

use App\Enums\UserRoles;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * queue.see opens the admin's Queue pages (pending and failed jobs); queue.edit retries or deletes jobs.
 * Superadmins get both here so existing databases have them without reseeding; fresh ones also get them from
 * database/data/permissions*.json.
 */
return new class extends Migration
{
    private const array PERMISSIONS = ['queue.see', 'queue.edit'];

    public function up(): void
    {
        $guard = config('auth.defaults.guard');
        $permissions = array_map(fn (string $name) => Permission::findOrCreate($name, $guard), self::PERMISSIONS);

        Role::where('name', UserRoles::SUPER->value)->where('guard_name', $guard)->first()
            ?->givePermissionTo($permissions);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::whereIn('name', self::PERMISSIONS)->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
