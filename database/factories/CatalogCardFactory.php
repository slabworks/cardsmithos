<?php

namespace Database\Factories;

use App\Enums\Tcg;
use App\Models\CatalogCard;
use App\Models\CatalogSet;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CatalogCard>
 */
class CatalogCardFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'catalog_set_id' => CatalogSet::factory(),
            'game' => Tcg::Pokemon,
            'external_id' => fake()->unique()->bothify('card-????'),
            'name' => 'Charizard',
            'number' => '4',
            'printed_number' => '4/102',
            'rarity' => 'Rare Holo',
            'language_code' => 'EN',
            'image_path' => null,
        ];
    }
}
