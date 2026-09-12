<?php

namespace Database\Factories;

use App\Enums\CustomerPlatform;
use App\Enums\ReferralSource;
use App\Models\Customer;
use App\Models\Team;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Customer>
 */
class CustomerFactory extends Factory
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
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'phone' => fake()->phoneNumber(),
            'platform' => fake()->randomElement(CustomerPlatform::cases()),
            'handle' => '@'.fake()->userName(),
            'referral_source' => fake()->randomElement(ReferralSource::cases()),
            'address_line' => null,
            'address_city' => null,
            'address_region' => null,
            'address_postal_code' => null,
            'address_country' => null,
            'notes' => fake()->optional(0.3)->sentence(),
        ];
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

    public function withNotes(): static
    {
        return $this->state(fn () => [
            'notes' => fake()->sentence(),
        ]);
    }
}
