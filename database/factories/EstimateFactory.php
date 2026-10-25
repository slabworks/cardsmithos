<?php

namespace Database\Factories;

use App\Enums\Currency;
use App\Enums\EstimateStatus;
use App\Models\Estimate;
use App\Models\ServiceWaiver;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Estimate> */
class EstimateFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'service_waiver_id' => ServiceWaiver::factory()->signed(),
            'team_id' => function (array $attributes): int {
                $waiver = ServiceWaiver::query()->whereKey($attributes['service_waiver_id'])->firstOrFail();

                return $waiver->team_id;
            },
            'status' => EstimateStatus::Draft,
            'currency' => Currency::Cad,
            'tax_basis_points' => 1300,
            'customer_name' => fake()->name(),
            'customer_email' => fake()->safeEmail(),
            'terms' => Estimate::TERMS,
        ];
    }

    public function sent(): static
    {
        return $this->state(fn () => [
            'status' => EstimateStatus::Sent,
            'published_at' => now(),
            'expires_at' => now()->addDays(30),
        ]);
    }

    public function responded(): static
    {
        return $this->sent()->state(fn () => [
            'status' => EstimateStatus::Responded,
            'responded_at' => now(),
            'signer_name' => fake()->name(),
        ]);
    }
}
