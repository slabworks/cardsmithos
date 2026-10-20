<?php

namespace Database\Factories;

use App\Enums\Currency;
use App\Models\BusinessSettings;
use App\Models\Team;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<BusinessSettings>
 */
class BusinessSettingsFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $company = fake()->unique()->company();

        return [
            'team_id' => Team::factory(),
            'company_name' => $company,
            'store_slug' => Str::slug($company),
            'bio' => fake()->sentence(12),
            'hourly_rate' => null,
            'default_fixed_rate' => null,
            'currency' => Currency::Usd,
            'tax_rate' => null,
            'contact_email' => fake()->safeEmail(),
            'contact_phone' => null,
            'instagram_handle' => null,
            'tiktok_handle' => null,
            'country' => 'CA',
            'location_name' => fake()->city(),
            'mailing_address' => null,
            'is_listed_in_directory' => false,
            'sends_shipping_instructions_on_sign' => true,
        ];
    }

    public function hourly(float $rate = 60): static
    {
        return $this->state(fn () => ['hourly_rate' => number_format($rate, 2, '.', '')]);
    }

    public function flat(float $rate = 25): static
    {
        return $this->state(fn () => ['default_fixed_rate' => number_format($rate, 2, '.', '')]);
    }

    public function listed(): static
    {
        return $this->state(fn () => ['is_listed_in_directory' => true]);
    }

    public function withTax(float $rate = 13): static
    {
        return $this->state(fn () => ['tax_rate' => number_format($rate, 2, '.', '')]);
    }
}
