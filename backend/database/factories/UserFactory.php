<?php

namespace Database\Factories;

use App\Enums\Role;
use App\Enums\Sex;
use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<User> */
class UserFactory extends Factory
{
    protected $model = User::class;

    public function definition(): array
    {
        return [
            'last_name' => fake()->lastName(),
            'first_name' => fake()->firstName(),
            'email' => fake()->unique()->safeEmail(),
            'password' => 'mot-de-passe-test-12',
            'role' => Role::Competitor,
            'status' => UserStatus::Active,
            'license_number' => fake()->numerify('########'),
            'birth_date' => fake()->date(max: '-18 years'),
            'sex' => fake()->randomElement(Sex::cases()),
            'email_verified_at' => now(),
        ];
    }

    public function manager(): static
    {
        return $this->state(['role' => Role::SportsManagement, 'license_number' => null, 'birth_date' => null, 'sex' => null]);
    }

    public function invited(): static
    {
        return $this->state(['status' => UserStatus::Invited, 'password' => null, 'email_verified_at' => null]);
    }

    public function disabled(): static
    {
        return $this->state(['status' => UserStatus::Disabled]);
    }
}
