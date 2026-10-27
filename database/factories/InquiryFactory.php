<?php

namespace Database\Factories;

use App\Models\Inquiry;
use App\Models\Team;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Inquiry> */
class InquiryFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'team_id' => Team::factory(),
            'name' => fake()->name(),
            'email' => fake()->safeEmail(),
            'cards' => [[
                'catalog_card_id' => null,
                'name' => 'Charizard',
                'tcg' => 'pokemon',
                'collector_number' => '4/102',
                'set_name' => 'Base Set',
                'notes' => 'Crease near the corner.',
            ]],
        ];
    }
}
