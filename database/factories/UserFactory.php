<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
            // two-factor sign-in already set up, as the admin panel requires; the secret is a real one, so tests can
            // work out the current code from it
            'app_authentication_secret' => (new Google2FA)->generateSecretKey(16),
            'app_authentication_recovery_codes' => null,
        ];
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }

    /**
     * Indicate that the user hasn't set up two-factor sign-in yet.
     */
    public function withoutAppAuthentication(): static
    {
        return $this->state(fn (array $attributes) => [
            'app_authentication_secret' => null,
            'app_authentication_recovery_codes' => null,
        ]);
    }
}
