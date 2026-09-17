<?php

namespace Database\Factories;

use App\Enums\CustomerCardStatus;
use App\Models\Card;
use App\Models\CardCustomerUpdate;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CardCustomerUpdate>
 */
class CardCustomerUpdateFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'card_id' => Card::factory(),
            'status' => CustomerCardStatus::Pending,
            'steps_taken' => null,
            'discussion' => null,
        ];
    }

    public function status(CustomerCardStatus $status): static
    {
        return $this->state(fn () => ['status' => $status]);
    }
}
