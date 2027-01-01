<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;

/** @extends Factory<User> */
class UserFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'password' => Hash::make('a-long-test-password'),
            'is_owner' => false,
            'remember_token' => null,
        ];
    }

    public function owner(): static
    {
        return $this->state(['is_owner' => true]);
    }
}
