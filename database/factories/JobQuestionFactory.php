<?php

namespace Database\Factories;

use App\Models\Job;
use App\Models\JobQuestion;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<JobQuestion>
 */
class JobQuestionFactory extends Factory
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
            'label' => fake()->sentence(4),
            'type' => 'text',
            'placeholder' => null,
            'help_text' => null,
            'options' => null,
            'is_required' => false,
            'sort_order' => 0,
        ];
    }
}
