<?php

namespace Database\Factories;

use App\Models\Job;
use App\Models\JobCriterion;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<JobCriterion>
 */
class JobCriterionFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'job_id' => Job::factory(),
            'name' => fake()->words(3, true),
            'description' => fake()->sentence(),
            'weight' => 25,
            'sort_order' => 0,
        ];
    }
}
