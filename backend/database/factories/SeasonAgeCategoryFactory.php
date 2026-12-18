<?php

namespace Database\Factories;

use App\Enums\Sex;
use App\Models\AgeCategory;
use App\Models\SeasonAgeCategory;
use App\Models\SportSeason;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<SeasonAgeCategory> */
class SeasonAgeCategoryFactory extends Factory
{
    protected $model = SeasonAgeCategory::class;

    public function definition(): array
    {
        return [
            'sport_season_id' => SportSeason::factory(),
            'age_category_id' => AgeCategory::factory(),
            'code' => fake()->unique()->bothify('C##??'),
            'sex' => Sex::Male,
            'min_birth_date' => null,
            'max_birth_date' => null,
        ];
    }
}
