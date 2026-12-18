<?php

namespace Database\Factories;

use App\Models\AgeCategory;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<AgeCategory> */
class AgeCategoryFactory extends Factory
{
    protected $model = AgeCategory::class;

    public function definition(): array
    {
        return ['name' => 'Catégorie '.fake()->unique()->numerify('######')];
    }
}
