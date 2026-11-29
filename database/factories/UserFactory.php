<?php

namespace Database\Factories;

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        foreach ([User::ROLE_ADMIN, User::ROLE_MANAGER, User::ROLE_CASHIER] as $code) {
            Role::firstOrCreate(['code' => $code], ['name' => ucfirst($code), 'status' => true]);
        }

        return [
            'role_id' => Role::where('code', User::ROLE_CASHIER)->value('id'),
            'staff_id' => strtoupper('STF-'.fake()->unique()->numerify('#####')),
            'full_name' => fake()->name(),
            'username' => fake()->unique()->userName(),
            'email' => fake()->unique()->safeEmail(),
            'phone' => fake()->numerify('0#########'),
            'password' => bcrypt('password'),
            'status' => true,
            'email_verified_at' => now(),
            'remember_token' => Str::random(10),
        ];
    }

    /**
     * Indicate that the model's email address should be unverified.
     *
     * @return $this
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }
}
