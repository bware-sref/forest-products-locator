<?php

namespace App\Models;

use Spatie\Permission\Models\Role as SpatieRole;

/**
 * Spatie's Role, plus the activity log (config/permission.php points here).
 * Which permissions a role has is a many-to-many change, logged by the Filament role pages.
 */
class Role extends SpatieRole
{
    use Concerns\AuditsChanges;

    protected $fillable = ['name', 'guard_name', 'updated_at', 'created_at'];
}
