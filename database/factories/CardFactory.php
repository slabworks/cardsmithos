<?php

namespace Database\Factories;

use App\Enums\CardCondition;
use App\Enums\CardStatus;
use App\Enums\RateType;
use App\Enums\Tcg;
use App\Models\Card;
use App\Models\Submission;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Card>
 */
class CardFactory extends Factory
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
            'name' => fake()->randomElement(['Charizard', 'Pikachu VMAX', 'Luffy Leader', 'Black Lotus', 'Jinx Alt Art']),
            'tcg' => fake()->randomElement(Tcg::cases()),
            'work_done' => null,
            'status' => CardStatus::Pending,
            'condition_before' => fake()->randomElement(CardCondition::cases()),
            'condition_after' => null,
            'restoration_time' => null,
            'rate_type' => RateType::Flat,
            'estimated_fee' => null,
            'fee_is_manual' => false,
        ];
    }

    public function status(CardStatus $status): static
    {
        return $this->state(fn () => ['status' => $status]);
    }

    public function hourly(int $seconds = 3600): static
    {
        return $this->state(fn () => ['rate_type' => RateType::Hourly, 'restoration_time' => $seconds]);
    }

    public function manualFee(float $fee): static
    {
        return $this->state(fn () => ['estimated_fee' => number_format($fee, 2, '.', ''), 'fee_is_manual' => true]);
    }
}
