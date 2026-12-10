<?php

namespace Database\Factories;

use App\Models\Role;
use App\Models\Department;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class UserFactory extends Factory
{
    protected static ?string $password;

    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),

            'password' => static::$password ??=
                Hash::make('Password@123'),

            'remember_token' => Str::random(10),

            'role_id' => Role::where('slug', 'client')
                ->firstOrFail()->id,

            'department_id' => Department::inRandomOrder()
                ->first()?->id,

            'phone' => fake()->numerify('06########'),
            'is_active' => true,
        ];
    }

    public function withRole(string $slug): static
    {
        return $this->state(fn () => [
            'role_id' => Role::where('slug', $slug)
                ->firstOrFail()->id,
        ]);
    }

    public function technician(): static
    {
        return $this->withRole('technician');
    }

    public function admin(): static
    {
        return $this->withRole('admin');
    }

    public function manager(): static
    {
        return $this->withRole('manager');
    }

    public function client(): static
    {
        return $this->withRole('client');
    }

    public function inactive(): static
    {
        return $this->state(fn () => [
            'is_active' => false,
        ]);
    }

    public function unverified(): static
    {
        return $this->state(fn () => [
            'email_verified_at' => null,
        ]);
    }
}