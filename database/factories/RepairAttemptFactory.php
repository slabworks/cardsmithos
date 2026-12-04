<?php

namespace Database\Factories;

use App\Models\CatalogCard;
use App\Models\RepairAttempt;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RepairAttempt>
 */
class RepairAttemptFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'catalog_card_id' => CatalogCard::factory(),
            'catalog_set_id' => fn (array $attributes) => CatalogCard::whereKey($attributes['catalog_card_id'])->firstOrFail()->catalog_set_id,
            'user_id' => User::factory(),
            'title' => fake()->sentence(),
            'body' => fake()->paragraph(),
        ];
    }
}
