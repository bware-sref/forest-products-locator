<?php

namespace App\Models;

use Spatie\Permission\Models\Permission as SpatiePermission;

/**
 * Spatie's Permission, plus the activity log (config/permission.php points here).
 */
class Permission extends SpatiePermission
{
    use Concerns\AuditsChanges;

    protected $fillable = ['name', 'guard_name', 'updated_at', 'created_at'];
}
