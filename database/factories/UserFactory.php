<?php

namespace Database\Factories;

use App\Enums\RoleName;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    public function definition(): array
    {
        return [
            'role_id' => fn () => $this->roleId(RoleName::Student),
            'name' => fake()->name(),
            'username' => fake()->unique()->userName(),
            'password' => 'kata-sandi-tes',
            'is_active' => true,
        ];
    }

    public function role(RoleName $role): static
    {
        return $this->state(fn () => ['role_id' => $this->roleId($role)]);
    }

    public function inactive(): static
    {
        return $this->state(['is_active' => false]);
    }

    private function roleId(RoleName $role): int
    {
        return Role::firstOrCreate(['name' => $role], ['description' => $role->getLabel()])->id;
    }
}
