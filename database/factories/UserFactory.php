<?php

namespace Database\Factories;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    protected static ?string $password;

    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'role' => Role::Patient->value,
            'telephone' => '+228 9'.fake()->numerify('# ## ## ##'),
            'date_naissance' => fake()->dateTimeBetween('-80 years', '-1 years'),
            'sexe' => fake()->randomElement(['M', 'F']),
            'actif' => true,
            'remember_token' => Str::random(10),
        ];
    }

    public function unverified(): static
    {
        return $this->state(fn () => ['email_verified_at' => null]);
    }

    public function role(Role $role): static
    {
        return $this->state(fn () => [
            'role' => $role->value,
            'code_unique_acces' => $role->isStaff() ? $role->codePrefix().'-'.Str::upper(Str::random(6)) : null,
        ]);
    }

    public function patient(): static
    {
        return $this->role(Role::Patient);
    }

    public function medecin(): static
    {
        return $this->role(Role::Medecin);
    }

    public function secretaire(): static
    {
        return $this->role(Role::Secretaire);
    }

    public function pharmacien(): static
    {
        return $this->role(Role::Pharmacien);
    }

    public function laborantin(): static
    {
        return $this->role(Role::Laborantin);
    }

    public function caissier(): static
    {
        return $this->role(Role::Caissier);
    }

    public function comptable(): static
    {
        return $this->role(Role::Comptable);
    }

    public function superAdmin(): static
    {
        return $this->role(Role::SuperAdmin);
    }
}
