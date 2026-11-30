<?php

namespace Database\Factories;

use App\Models\Application;
use App\Models\ApplicationAnswer;
use App\Models\JobQuestion;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ApplicationAnswer>
 */
class ApplicationAnswerFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'application_id' => Application::factory(),
            'job_question_id' => JobQuestion::factory(),
            'question_label' => fake()->sentence(4),
            'question_type' => 'text',
            'answer_text' => fake()->sentence(),
            'answer_json' => null,
            'document_id' => null,
        ];
    }
}
