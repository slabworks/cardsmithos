<?php

namespace Database\Factories;

use App\Enums\ExpenseCategory;
use App\Models\Expense;
use App\Models\Team;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Expense>
 */
class ExpenseFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $category = ExpenseCategory::cases()[fake()->numberBetween(0, count(ExpenseCategory::cases()) - 1)];

        return [
            'team_id' => Team::factory(),
            'user_id' => null,
            'description' => fake()->randomElement($this->descriptionsFor($category)),
            'amount' => fake()->randomFloat(2, 5, 300),
            'category' => $category,
            'occurred_at' => fake()->dateTimeBetween('-2 months', 'now')->format('Y-m-d'),
            'notes' => fake()->optional(0.2)->sentence(),
        ];
    }

    /**
     * @return list<string>
     */
    private function descriptionsFor(ExpenseCategory $category): array
    {
        return match ($category) {
            ExpenseCategory::Supplies => ['Microfiber cloths', 'Card sleeves (100ct)', 'Pressing plates', 'Centering tool'],
            ExpenseCategory::Shipping => ['Canada Post labels', 'Bubble mailers', 'Rigid toploaders'],
            ExpenseCategory::Equipment => ['Heat press', 'Ring light', 'Desktop humidifier'],
            ExpenseCategory::Software => ['Adobe Creative Cloud', 'Accounting software'],
            ExpenseCategory::Marketing => ['Instagram ads', 'Card show table fee'],
            ExpenseCategory::Other => ['Studio rent share', 'Parking at the show'],
        };
    }
}
