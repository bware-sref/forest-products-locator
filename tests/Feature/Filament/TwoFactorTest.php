<?php

use App\Enums\UserRoles;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\Pages\ViewUser;
use App\Models\User;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Auth\Pages\EditProfile;
use Filament\Auth\Pages\Login;
use Filament\Events\ServingFilament;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use PragmaRX\Google2FA\Google2FA;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Permission;

/**
 * Two-factor sign-in: the admin panel requires a code from an authenticator app, and a Superadmin can reset it
 * for someone who has lost their app and recovery codes.
 */
beforeEach(function () {
    Filament::setCurrentPanel('admin');
    ServingFilament::dispatch();
});

function currentCode(User $user): string
{
    return (new Google2FA)->getCurrentOtp($user->getAppAuthenticationSecret());
}

function lastUserActivity(User $user): ?Activity
{
    return Activity::query()->where('subject_type', $user->getMorphClass())->where('subject_id', $user->id)->latest('id')->first();
}

describe('requiring it', function () {
    test('someone who hasn\'t set it up is sent to set it up before using the panel', function () {
        $user = User::factory()->withoutAppAuthentication()->create();
        $user->givePermissionTo(Permission::findOrCreate('mills.see', 'web'));

        $this->actingAs($user)->get('/admin')->assertRedirect('/admin/multi-factor-authentication/set-up');
    });

    test('someone who has set it up gets into the panel', function () {
        $this->actingAs(filamentUser(['mills.see']))->get('/admin')->assertOk();
    });
});

describe('signing in', function () {
    test('the right password alone isn\'t enough: it asks for a code', function () {
        $user = filamentUser(['mills.see']);

        Livewire::test(Login::class)
            ->fillForm(['email' => $user->email, 'password' => 'password'])
            ->call('authenticate')
            ->assertSet('userUndertakingMultiFactorAuthentication', fn ($value) => filled($value));

        $this->assertGuest();
    });

    test('the password and the current code sign in', function () {
        $user = filamentUser(['mills.see']);

        $login = Livewire::test(Login::class)
            ->fillForm(['email' => $user->email, 'password' => 'password'])
            ->call('authenticate');

        $login->set('data.multiFactor.app.code', currentCode($user))->call('authenticate')->assertHasNoErrors();

        $this->assertAuthenticatedAs($user);
    });

    test('a wrong code doesn\'t sign in', function () {
        $user = filamentUser(['mills.see']);

        Livewire::test(Login::class)
            ->fillForm(['email' => $user->email, 'password' => 'password'])
            ->call('authenticate')
            ->set('data.multiFactor.app.code', currentCode($user) === '000000' ? '111111' : '000000')
            ->call('authenticate')
            ->assertHasErrors('data.multiFactor.app.code');

        $this->assertGuest();
    });

    test('a recovery code signs in once, and is used up', function () {
        $user = filamentUser(['mills.see']);
        $provider = AppAuthentication::make()->recoverable();
        $codes = $provider->generateRecoveryCodes();
        $provider->saveRecoveryCodes($user, $codes);

        $signIn = fn () => Livewire::test(Login::class)
            ->fillForm(['email' => $user->email, 'password' => 'password'])
            ->call('authenticate')
            ->set('data.multiFactor.app.useRecoveryCode', true)
            ->set('data.multiFactor.app.recoveryCode', $codes[0])
            ->call('authenticate');

        $signIn()->assertHasNoErrors();
        $this->assertAuthenticatedAs($user);
        expect($user->fresh()->getAppAuthenticationRecoveryCodes())->toHaveCount(count($codes) - 1);

        auth()->guard()->logout();

        $signIn()->assertHasErrors('data.multiFactor.app.recoveryCode');
        $this->assertGuest();
    });
});

describe('storing it', function () {
    test('the secret is encrypted in the database and never written to the activity log', function () {
        $user = User::factory()->withoutAppAuthentication()->create();
        $secret = (new Google2FA)->generateSecretKey(16);

        $user->saveAppAuthenticationSecret($secret);

        $stored = DB::table('users')->where('id', $user->id)->value('app_authentication_secret');
        $activity = lastUserActivity($user);
        $logged = json_encode([$activity->properties, $activity->attribute_changes]);

        expect($stored)->not->toBe($secret)->not->toContain($secret)
            ->and($user->fresh()->getAppAuthenticationSecret())->toBe($secret)
            ->and($logged)->not->toContain($secret)->not->toContain('app_authentication')
            ->and($activity->attribute_changes['old'])->toBe(['two_factor' => User::TWO_FACTOR_OFF])
            ->and($activity->attribute_changes['attributes'])->toBe(['two_factor' => User::TWO_FACTOR_ON]);
    });
});

describe('resetting it', function () {
    test('a Superadmin can reset someone\'s two-factor sign-in, and the activity log records it', function () {
        $super = filamentUser(['users.edit', 'mills.see'], UserRoles::SUPER);
        $editor = filamentUser(['mills.see'], UserRoles::EDITOR);
        $this->actingAs($super);

        Livewire::test(EditUser::class, ['record' => $editor->getRouteKey()])
            ->assertActionVisible('resetTwoFactor')
            ->callAction('resetTwoFactor')
            ->assertNotified('Two-factor sign-in reset');

        $activity = lastUserActivity($editor);

        expect($editor->fresh()->getAppAuthenticationSecret())->toBeNull()
            ->and($editor->fresh()->getAppAuthenticationRecoveryCodes())->toBeNull()
            ->and($activity->causer->is($super))->toBeTrue()
            ->and($activity->attribute_changes['attributes'])->toBe(['two_factor' => User::TWO_FACTOR_OFF]);
    });

    test('it\'s also on the user\'s view page', function () {
        $this->actingAs(filamentUser(['users.edit', 'mills.see'], UserRoles::SUPER));

        Livewire::test(ViewUser::class, ['record' => filamentUser()->getRouteKey()])
            ->assertActionVisible('resetTwoFactor');
    });

    test('an Administrator can\'t reset it, for someone else or for themselves', function () {
        // Administrators can view other users but edit only themselves (UserResource::recordAllows())
        $admin = filamentUser(['users.edit', 'mills.see'], UserRoles::ADMIN);
        $this->actingAs($admin);

        Livewire::test(ViewUser::class, ['record' => filamentUser()->getRouteKey()])
            ->assertActionHidden('resetTwoFactor');
        Livewire::test(EditUser::class, ['record' => $admin->getRouteKey()])
            ->assertActionHidden('resetTwoFactor');
    });

    test('there\'s nothing to reset for someone who hasn\'t set it up', function () {
        $this->actingAs(filamentUser(['users.edit', 'mills.see'], UserRoles::SUPER));
        $user = User::factory()->withoutAppAuthentication()->create();

        Livewire::test(EditUser::class, ['record' => $user->getRouteKey()])
            ->assertActionHidden('resetTwoFactor');
    });
});

describe('the profile page', function () {
    test('it shows two-factor sign-in, with new recovery codes and turning it off on offer', function () {
        $this->actingAs(filamentUser(['mills.see']));

        $this->get('/admin/profile')->assertOk()
            ->assertSee('Authenticator app')
            ->assertSee('Regenerate recovery codes')
            ->assertSee('Turn off');
    });

    test('anyone can change their own name', function () {
        $user = filamentUser(['mills.see']);
        $this->actingAs($user);

        Livewire::test(EditProfile::class)
            ->fillForm(['name' => 'New Name'])
            ->call('save')
            ->assertHasNoFormErrors();

        expect($user->fresh()->name)->toBe('New Name');
    });

    test('changing your password needs your current password', function () {
        $user = filamentUser(['mills.see']);
        $this->actingAs($user);

        Livewire::test(EditProfile::class)
            ->fillForm(['password' => 'a-new-long-password', 'passwordConfirmation' => 'a-new-long-password', 'currentPassword' => 'wrong'])
            ->call('save')
            ->assertHasFormErrors(['currentPassword']);

        Livewire::test(EditProfile::class)
            ->fillForm(['password' => 'a-new-long-password', 'passwordConfirmation' => 'a-new-long-password', 'currentPassword' => 'password'])
            ->call('save')
            ->assertHasNoFormErrors();

        expect(Hash::check('a-new-long-password', $user->fresh()->password))->toBeTrue();
    });
});
