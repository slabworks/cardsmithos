<?php

namespace Database\Factories;

use App\Enums\CardStatus;
use App\Enums\TreatmentStage;
use App\Models\Card;
use App\Models\CardTreatment;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<CardTreatment> */
class CardTreatmentFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'card_id' => Card::factory()->state(['status' => CardStatus::InProgress]),
            'user_id' => null,
            'stage' => TreatmentStage::Humidifying,
            'started_at' => now(),
        ];
    }

    public function due(): static
    {
        return $this->state(fn () => ['remind_at' => now()->subMinute()]);
    }

    public function ended(): static
    {
        return $this->state(fn () => ['ended_at' => now()]);
    }
}
