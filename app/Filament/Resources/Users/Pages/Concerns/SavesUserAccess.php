<?php

namespace App\Filament\Resources\Users\Pages\Concerns;

use App\Filament\Concerns\LogsRelationChanges;
use App\Filament\Resources\Users\Schemas\UserForm;
use App\Models\User;

/**
 * What UserCrudController::store()/update() + cleanUpRequest() do, for the Filament create and edit pages.
 *
 * The Role & Access section is hidden from users without roles.edit and permissions.edit, and hidden fields
 * aren't in the form data: then role and state are left alone (Backpack: "only when roles were posted").
 */
trait SavesUserAccess
{
    use LogsRelationChanges;

    protected bool $roleSubmitted = false;

    protected ?int $roleId = null;

    protected static function loggedRelations(): array
    {
        return ['roles', 'permissions'];
    }

    /**
     * Take role_id out of the data (it isn't a column), and drop the state unless the role is State Agent.
     */
    protected function pullRole(array $data): array
    {
        $this->roleSubmitted = array_key_exists('role_id', $data);

        if (! $this->roleSubmitted) {
            return $data;
        }

        $this->roleId = filled($data['role_id']) ? (int) $data['role_id'] : null;
        unset($data['role_id']);

        if (! UserForm::isAgentRole($this->roleId)) {
            $data['state_id'] = null;
        }

        return $data;
    }

    protected function saveRole(User $user): void
    {
        if ($this->roleSubmitted) {
            $user->syncRoles($this->roleId !== null ? [$this->roleId] : []);
        }
    }
}
