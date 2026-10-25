<?php

namespace Database\Factories;

use App\Enums\Tcg;
use App\Models\Estimate;
use App\Models\EstimateItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<EstimateItem> */
class EstimateItemFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'estimate_id' => Estimate::factory(),
            'position' => 1,
            'name' => 'Charizard',
            'tcg' => Tcg::Pokemon,
            'collector_number' => '4',
            'set_name' => 'Base Set',
            'fee_cents' => 6500,
        ];
    }
}
