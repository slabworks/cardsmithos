<?php

namespace Database\Factories;

use App\Models\Customer;
use App\Models\ServiceWaiver;
use App\Models\Team;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ServiceWaiver>
 */
class ServiceWaiverFactory extends Factory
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
            'customer_id' => null,
            'expires_at' => now()->addDays(config()->integer('cardsmithos.waiver.expiration_days')),
            'signed_at' => null,
            'signer_name' => null,
            'signer_email' => null,
            'signer_ip' => null,
            'signer_user_agent' => null,
            'agreement_text' => null,
            'package_code' => null,
            'shipping_instructions_sent_at' => null,
        ];
    }

    public function forCustomer(Customer $customer): static
    {
        return $this->state(fn () => [
            'team_id' => $customer->team_id,
            'customer_id' => $customer->id,
        ]);
    }

    public function signed(): static
    {
        return $this->state(fn () => [
            'signed_at' => now()->subDay(),
            'signer_name' => fake()->name(),
            'signer_email' => fake()->safeEmail(),
            'signer_ip' => fake()->ipv4(),
            'signer_user_agent' => fake()->userAgent(),
            'agreement_text' => config('cardsmithos.waiver.agreement_text'),
        ]);
    }

    public function expired(): static
    {
        return $this->state(fn () => ['expires_at' => now()->subDay()]);
    }
}
