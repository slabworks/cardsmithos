<?php

namespace Database\Factories;

use App\Enums\Tcg;
use App\Models\CatalogSet;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CatalogSet>
 */
class CatalogSetFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'game' => Tcg::Pokemon,
            'external_id' => fake()->unique()->bothify('set-????'),
            'name' => 'Base',
            'code' => 'BS',
            'series' => 'Base',
            'language_code' => 'EN',
            'released_on' => '1999-01-09',
            'remote_total' => 102,
            'synced_at' => now(),
        ];
    }
}
