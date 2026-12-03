<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    protected static ?string $password = null;

    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'role' => User::ROLE_CUSTOMER,
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('secret-pass-123'),
            'remember_token' => null,
        ];
    }

    public function admin(): static
    {
        return $this->state(['role' => User::ROLE_ADMIN]);
    }

    public function agent(): static
    {
        return $this->state(['role' => User::ROLE_AGENT]);
    }
}
