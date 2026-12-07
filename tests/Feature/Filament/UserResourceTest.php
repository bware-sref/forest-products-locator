<?php

use App\Enums\PublicationStatus;
use App\Enums\UserRoles;
use App\Filament\Resources\Roles\Pages\CreateRole;
use App\Filament\Resources\Roles\Pages\EditRole;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Models\User;
use App\Support\ActivitySource;
use Filament\Events\ServingFilament;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Filament trial panel: users, roles and permissions, held to the same rules as Backpack's
 * UserCrudController / ValidatesUserRoles / KeepsLastSuperadmin / BlockIncompleteStateAgents
 * (UserRoleRulesTest covers the Backpack side).
 */
beforeEach(function () {
    Filament::setCurrentPanel('filament');
    ServingFilament::dispatch();

    $this->state = namedState('Georgia', 'GA');
    // the State field only offers states with approved mills (State::has('mills') applies ApprovedScope), like Backpack's
    makePendingMill(['state_id' => $this->state->id, 'status' => PublicationStatus::Approved]);
    $this->superRole = Role::findOrCreate(UserRoles::SUPER->value, 'web');
    $this->adminRole = Role::findOrCreate(UserRoles::ADMIN->value, 'web');
    $this->editorRole = Role::findOrCreate(UserRoles::EDITOR->value, 'web');
    $this->agentRole = Role::findOrCreate(UserRoles::AGENT->value, 'web');
});

/**
 * A Superadmin who can manage users, roles and permissions, like the real role.
 */
function filamentSuper(): User
{
    return filamentUser(['users.edit', 'roles.edit', 'permissions.edit', 'mills.see'], UserRoles::SUPER);
}

function newUserData(array $overrides = []): array
{
    return [
        'name' => 'New Person',
        'email' => 'new.person@example.com',
        'password' => 'correct horse battery',
        'password_confirmation' => 'correct horse battery',
        ...$overrides,
    ];
}

describe('getting into the panel', function () {
    it('keeps out a State Agent with no state, instead of letting them in unscoped', function () {
        $this->actingAs(filamentUser(['mills.see'], UserRoles::AGENT));

        $this->get('/filament')->assertForbidden();
    });

    it('keeps out a State Agent whose state no longer exists', function () {
        $this->actingAs(filamentUser(['mills.see'], UserRoles::AGENT, 999999));

        $this->get('/filament')->assertForbidden();
    });

    it('lets in a State Agent with a state', function () {
        $this->actingAs(filamentStateAgent($this->state->id, ['mills.see']));

        $this->get('/filament')->assertOk();
    });
});

describe('who can edit and delete whom', function () {
    it('lets someone with users.edit edit only their own account unless they\'re a Superadmin', function () {
        $editor = filamentUser(['users.edit'], UserRoles::EDITOR);
        $other = filamentUser(['mills.see'], UserRoles::EDITOR);
        $this->actingAs($editor);

        $this->get("/filament/users/{$editor->id}/edit")->assertOk();
        $this->get("/filament/users/{$other->id}/edit")->assertForbidden();
    });

    it('lets a Superadmin edit anyone', function () {
        $other = filamentUser(['mills.see'], UserRoles::EDITOR);
        $this->actingAs(filamentSuper());

        $this->get("/filament/users/{$other->id}/edit")->assertOk();
    });

    it('hides users from someone without users permissions', function () {
        $this->actingAs(filamentUser(['mills.see']));

        $this->get('/filament/users')->assertForbidden();
    });

    it('can\'t delete the last Superadmin, but can once there\'s another', function () {
        $super = filamentSuper();
        $this->actingAs($super);

        Livewire::test(EditUser::class, ['record' => $super->getRouteKey()])->assertActionHidden('delete');

        filamentUser([], UserRoles::SUPER);

        Livewire::test(EditUser::class, ['record' => $super->getRouteKey()])->assertActionVisible('delete');
    });

    it('can\'t take the Superadmin role from the last Superadmin', function () {
        $super = filamentSuper();
        $this->actingAs($super);

        Livewire::test(EditUser::class, ['record' => $super->getRouteKey()])
            ->fillForm(['role_id' => $this->adminRole->id])
            ->call('save')
            ->assertHasFormErrors(['role_id']);

        expect($super->fresh()->hasRole(UserRoles::SUPER))->toBeTrue();
    });
});

describe('creating a user', function () {
    beforeEach(fn () => $this->actingAs(filamentSuper()));

    it('refuses the State Agent role without a state', function () {
        Livewire::test(CreateUser::class)
            ->fillForm(newUserData(['role_id' => $this->agentRole->id]))
            ->call('create')
            ->assertHasFormErrors(['state_id' => 'required']);

        expect(User::where('email', 'new.person@example.com')->exists())->toBeFalse();
    });

    it('saves a State Agent with a state, and a hashed password', function () {
        Livewire::test(CreateUser::class)
            ->assertFormFieldHidden('state_id')
            ->fillForm(newUserData(['role_id' => $this->agentRole->id]))
            ->assertFormFieldVisible('state_id')
            ->fillForm(['state_id' => $this->state->id])
            ->call('create')
            ->assertHasNoFormErrors();

        $user = User::where('email', 'new.person@example.com')->sole();
        expect($user->state_id)->toBe($this->state->id)
            ->and($user->roles->pluck('name')->all())->toBe([UserRoles::AGENT->value])
            ->and(Hash::check('correct horse battery', $user->password))->toBeTrue();
    });

    it('doesn\'t keep a state for other roles', function () {
        Livewire::test(CreateUser::class)
            ->fillForm(newUserData(['role_id' => $this->agentRole->id, 'state_id' => $this->state->id]))
            ->fillForm(['role_id' => $this->editorRole->id])
            ->call('create')
            ->assertHasNoFormErrors();

        expect(User::where('email', 'new.person@example.com')->sole()->state_id)->toBeNull();
    });

    it('requires a password and a matching confirmation', function () {
        Livewire::test(CreateUser::class)
            ->fillForm(newUserData(['password' => '', 'password_confirmation' => '']))
            ->call('create')
            ->assertHasFormErrors(['password' => 'required']);

        Livewire::test(CreateUser::class)
            ->fillForm(newUserData(['password_confirmation' => 'something else']))
            ->call('create')
            ->assertHasFormErrors(['password']);
    });

    it('refuses an email that\'s taken', function () {
        filamentUser()->update(['email' => 'taken@example.com']);

        Livewire::test(CreateUser::class)
            ->fillForm(newUserData(['email' => 'taken@example.com']))
            ->call('create')
            ->assertHasFormErrors(['email' => 'unique']);
    });

    it('allows a user with no role', function () {
        Livewire::test(CreateUser::class)
            ->fillForm(newUserData())
            ->call('create')
            ->assertHasNoFormErrors();

        expect(User::where('email', 'new.person@example.com')->sole()->roles)->toBeEmpty();
    });
});

describe('updating a user', function () {
    beforeEach(function () {
        $this->actingAs(filamentSuper());
        $this->person = filamentUser(['mills.see'], UserRoles::EDITOR);
    });

    it('switches a user to a different role, keeping only one', function () {
        Livewire::test(EditUser::class, ['record' => $this->person->getRouteKey()])
            ->assertFormSet(['role_id' => $this->editorRole->id])
            ->fillForm(['role_id' => $this->adminRole->id])
            ->call('save')
            ->assertHasNoFormErrors();

        expect($this->person->fresh()->roles->pluck('name')->all())->toBe([UserRoles::ADMIN->value]);
    });

    it('refuses the State Agent role without a state', function () {
        Livewire::test(EditUser::class, ['record' => $this->person->getRouteKey()])
            ->fillForm(['role_id' => $this->agentRole->id])
            ->call('save')
            ->assertHasFormErrors(['state_id' => 'required']);
    });

    it('won\'t remove an existing State Agent\'s state', function () {
        $agent = filamentStateAgent($this->state->id, ['mills.see']);

        Livewire::test(EditUser::class, ['record' => $agent->getRouteKey()])
            ->fillForm(['state_id' => null])
            ->call('save')
            ->assertHasFormErrors(['state_id' => 'required']);

        expect($agent->fresh()->state_id)->toBe($this->state->id);
    });

    it('keeps the current password when the field is left blank', function () {
        $before = $this->person->password;

        Livewire::test(EditUser::class, ['record' => $this->person->getRouteKey()])
            ->fillForm(['name' => 'Renamed'])
            ->call('save')
            ->assertHasNoFormErrors();

        expect($this->person->fresh())->name->toBe('Renamed')->password->toBe($before);
    });

    it('logs a role change as an admin edit by the user', function () {
        $super = auth()->user();

        Livewire::test(EditUser::class, ['record' => $this->person->getRouteKey()])
            ->fillForm(['role_id' => $this->adminRole->id])
            ->call('save');

        $activity = Activity::query()->where('description', 'like', 'updated roles%')->latest('id')->first();

        expect($activity)->not->toBeNull()
            ->and($activity->log_name)->toBe(ActivitySource::ADMIN)
            ->and($activity->causer?->is($super))->toBeTrue()
            ->and($activity->properties['old'])->toBe(['roles' => UserRoles::EDITOR->value])
            ->and($activity->properties['attributes'])->toBe(['roles' => UserRoles::ADMIN->value]);
    });
});

describe('editing your own account without roles.edit and permissions.edit', function () {
    it('has no Role & Access section, and leaves role and state alone', function () {
        $agent = filamentUser(['users.edit', 'mills.see'], UserRoles::AGENT, $this->state->id);
        $this->actingAs($agent);

        Livewire::test(EditUser::class, ['record' => $agent->getRouteKey()])
            ->assertFormFieldHidden('role_id')
            ->fillForm(['name' => 'Renamed Agent'])
            ->call('save')
            ->assertHasNoFormErrors();

        expect($agent->fresh())
            ->name->toBe('Renamed Agent')
            ->state_id->toBe($this->state->id)
            ->and($agent->fresh()->hasRole(UserRoles::AGENT))->toBeTrue();
    });
});

describe('list', function () {
    it('filters by role', function () {
        $editor = filamentUser([], UserRoles::EDITOR);
        $admin = filamentUser([], UserRoles::ADMIN);
        $this->actingAs(filamentSuper());

        Livewire::test(ListUsers::class)
            ->filterTable('role', $this->editorRole->id)
            ->assertCanSeeTableRecords([$editor])
            ->assertCanNotSeeTableRecords([$admin]);
    });
});

describe('roles and permissions', function () {
    it('creates a role on the web guard with its permissions, and logs them', function () {
        $see = Permission::findOrCreate('faqs.see', 'web');
        $this->actingAs(filamentSuper());

        Livewire::test(CreateRole::class)
            ->fillForm(['name' => 'FAQ Reader', 'permissions' => [$see->id]])
            ->call('create')
            ->assertHasNoFormErrors();

        $role = Role::where('name', 'FAQ Reader')->sole();
        expect($role->guard_name)->toBe('web')
            ->and($role->permissions->pluck('name')->all())->toBe(['faqs.see'])
            ->and(Activity::query()->where('subject_id', $role->id)->where('description', 'like', 'updated permissions%')->exists())->toBeTrue();
    });

    it('changes a role\'s permissions, which Backpack and Filament both see at once', function () {
        $see = Permission::findOrCreate('faqs.see', 'web');
        $member = filamentUser([], UserRoles::EDITOR);
        $this->actingAs(filamentSuper());

        Livewire::test(EditRole::class, ['record' => $this->editorRole->getRouteKey()])
            ->fillForm(['permissions' => [$see->id]])
            ->call('save')
            ->assertHasNoFormErrors();

        expect($member->fresh()->can('faqs.see'))->toBeTrue();
    });

    it('refuses a duplicate role name', function () {
        $this->actingAs(filamentSuper());

        Livewire::test(CreateRole::class)
            ->fillForm(['name' => UserRoles::EDITOR->value])
            ->call('create')
            ->assertHasFormErrors(['name' => 'unique']);
    });

    it('hides roles and permissions from users without those permissions', function () {
        $this->actingAs(filamentUser(['users.edit']));

        $this->get('/filament/roles')->assertForbidden();
        $this->get('/filament/permissions')->assertForbidden();
    });
});
