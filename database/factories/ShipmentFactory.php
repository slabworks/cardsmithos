<?php

namespace Database\Factories;

use App\Enums\ShipmentCarrier;
use App\Enums\ShipmentDirection;
use App\Models\Shipment;
use App\Models\Submission;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Shipment>
 */
class ShipmentFactory extends Factory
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
            'direction' => ShipmentDirection::Outbound,
            'amount' => fake()->randomFloat(2, 5, 60),
            'shipped_at' => fake()->dateTimeBetween('-1 month', 'now')->format('Y-m-d'),
            'carrier' => fake()->randomElement(ShipmentCarrier::cases()),
            'reference' => null,
            'tracking_number' => fake()->bothify('##??########'),
            'address_line' => null,
            'address_city' => null,
            'address_region' => null,
            'address_postal_code' => null,
            'address_country' => null,
        ];
    }

    public function inbound(): static
    {
        return $this->state(fn () => ['direction' => ShipmentDirection::Inbound]);
    }

    public function outbound(): static
    {
        return $this->state(fn () => ['direction' => ShipmentDirection::Outbound]);
    }

    public function withAddress(): static
    {
        return $this->state(fn () => [
            'address_line' => fake()->streetAddress(),
            'address_city' => fake()->city(),
            'address_region' => 'ON',
            'address_postal_code' => 'M5V 2T6',
            'address_country' => 'CA',
        ]);
    }
}
