<?php

namespace Database\Factories;

use App\Enums\UserRole;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Default: an active analyst of a client (sends, reviews, analyzes).
 *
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
            'tenant_id' => Tenant::factory(),
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
        ];
    }

    /** role is not mass assignable: set after making. */
    public function role(UserRole $role): static
    {
        return $this->afterMaking(fn (User $user) => $user->forceFill(['role' => $role]));
    }

    public function manager(): static
    {
        return $this->role(UserRole::Manager);
    }

    public function analyst(): static
    {
        return $this->role(UserRole::Analyst);
    }

    public function reader(): static
    {
        return $this->role(UserRole::Reader);
    }

    /** The platform's: no tenant. */
    public function superAdmin(): static
    {
        return $this->state(fn () => ['tenant_id' => null])->role(UserRole::SuperAdmin);
    }

    public function deactivated(): static
    {
        return $this->afterMaking(fn (User $user) => $user->forceFill(['deactivated_at' => now()]));
    }

    /** Invited, password never set. */
    public function invited(): static
    {
        return $this->afterMaking(fn (User $user) => $user->forceFill(['invited_at' => now(), 'invitation_accepted_at' => null]));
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
}
