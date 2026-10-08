<?php

namespace Database\Factories;

use App\Enums\PaymentMethod;
use App\Models\Payment;
use App\Models\Submission;
use App\Models\Team;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Payment>
 */
class PaymentFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'submission_id' => Submission::factory(),
            'amount' => fake()->randomFloat(2, 10, 500),
            'paid_at' => fake()->dateTimeBetween('-1 month', 'now')->format('Y-m-d'),
            'method' => fake()->randomElement(PaymentMethod::cases()),
            'reference' => fake()->optional()->bothify('REF-####'),
            'note' => null,
        ];
    }

    /**
     * A payment that is not tied to a submission.
     */
    public function oneOff(): static
    {
        return $this->state(function (array $attributes): array {
            return [
                'team_id' => $attributes['team_id'] ?? Team::factory(),
                'submission_id' => null,
                'note' => $attributes['note'] ?? fake()->sentence(3),
            ];
        });
    }
}
