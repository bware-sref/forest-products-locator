<?php

namespace App\Filament\Concerns;

use BackedEnum;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/**
 * For resources whose records every state shares (mill types, wood species): State Agents may see and add them,
 * but not edit or delete them, since that would change every state's mills. Mirrors the cantUpdateOrDelete list
 * in App\Traits\SetsUpForStateAgents. Use alongside UsesTablePermissions.
 */
trait SharedAcrossStates
{
    use UsesTablePermissions {
        getAuthorizationResponse as tablePermissionResponse;
    }

    private const array AGENT_DENIED = ['update', 'delete', 'deleteAny', 'replicate', 'forceDelete', 'forceDeleteAny', 'restore', 'restoreAny', 'reorder'];

    public static function getAuthorizationResponse(string|UnitEnum $action, ?Model $record = null): Response
    {
        $name = $action instanceof BackedEnum ? (string) $action->value : ($action instanceof UnitEnum ? $action->name : $action);

        if (\in_array($name, self::AGENT_DENIED, true) && auth()->user()?->isStateAgent()) {
            return Response::deny();
        }

        return static::tablePermissionResponse($action, $record);
    }
}
