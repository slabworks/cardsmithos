<?php

namespace Database\Factories;

use App\Models\Team;
use App\Models\Todo;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Todo>
 */
class TodoFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'team_id' => Team::factory(),
            'user_id' => null,
            'body' => fake()->randomElement([
                'Email Jordan about the return',
                'Send return shipping instructions to Sam',
                'Follow up on the unsigned waiver',
                'Order more penny sleeves',
                'Text Casey that the submission is ready',
            ]),
            'due_on' => null,
            'remind_on' => null,
            'remind_days_before' => null,
            'reminder_sent_at' => null,
            'completed_at' => null,
        ];
    }

    /**
     * Indicate that the to-do is finished.
     */
    public function completed(): static
    {
        return $this->state(fn (): array => [
            'completed_at' => now(),
        ]);
    }
}
