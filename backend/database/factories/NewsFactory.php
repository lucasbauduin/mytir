<?php

namespace Database\Factories;

use App\Enums\NewsStatus;
use App\Models\News;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<News> */
class NewsFactory extends Factory
{
    protected $model = News::class;

    public function definition(): array
    {
        return [
            'title' => fake()->sentence(4),
            'content' => fake()->paragraphs(2, true),
            'status' => NewsStatus::Draft,
            'created_by' => User::factory()->manager(),
        ];
    }

    public function published(): static
    {
        return $this->state(['status' => NewsStatus::Published, 'published_at' => now(), 'announced_at' => now()]);
    }

    public function archived(): static
    {
        return $this->state(['status' => NewsStatus::Archived, 'published_at' => now()->subDay(), 'announced_at' => now()->subDay()]);
    }
}
