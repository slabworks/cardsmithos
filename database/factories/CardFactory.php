<?php

namespace Database\Factories;

use App\Enums\CardCondition;
use App\Enums\CardStatus;
use App\Enums\RateType;
use App\Enums\Tcg;
use App\Models\Card;
use App\Models\Submission;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Card>
 */
class CardFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $tcg = Tcg::cases()[fake()->numberBetween(0, count(Tcg::cases()) - 1)];

        return [
            'submission_id' => Submission::factory(),
            'name' => fake()->randomElement($this->namesFor($tcg)),
            'tcg' => $tcg,
            'work_done' => null,
            'status' => CardStatus::Pending,
            'condition_before' => fake()->randomElement(CardCondition::cases()),
            'condition_after' => null,
            'restoration_time' => null,
            'rate_type' => RateType::Flat,
            'estimated_fee' => null,
            'declared_value' => null,
            'fee_is_manual' => false,
        ];
    }

    public function status(CardStatus $status): static
    {
        return $this->state(fn () => ['status' => $status]);
    }

    public function inProgress(): static
    {
        return $this->state(fn () => [
            'status' => CardStatus::InProgress,
            'work_done' => 'Surface clean in progress.',
            'restoration_time' => 1200,
        ]);
    }

    public function repaired(): static
    {
        return $this->state(fn () => [
            'status' => CardStatus::Repaired,
            'condition_after' => CardCondition::NearMint,
            'work_done' => 'Crease pressed, surface cleaned, corners touched up.',
            'restoration_time' => 3600,
        ]);
    }

    public function failed(): static
    {
        return $this->state(fn () => [
            'status' => CardStatus::Failed,
            'condition_after' => CardCondition::Damaged,
            'work_done' => 'Stopped after the back started to delaminate.',
            'restoration_time' => 900,
        ]);
    }

    public function completed(): static
    {
        return $this->state(fn () => [
            'status' => CardStatus::Complete,
            'condition_after' => CardCondition::NearMint,
            'work_done' => fake()->randomElement([
                'Pressed the crease and cleaned the surface.',
                'Corner touch-up and light press.',
                'Surface clean, whitening, and press.',
            ]),
            'restoration_time' => fake()->numberBetween(1800, 7200),
        ]);
    }

    public function hourly(int $seconds = 3600): static
    {
        return $this->state(fn () => ['rate_type' => RateType::Hourly, 'restoration_time' => $seconds]);
    }

    public function manualFee(float $fee): static
    {
        return $this->state(fn () => ['estimated_fee' => number_format($fee, 2, '.', ''), 'fee_is_manual' => true]);
    }

    /**
     * @return list<string>
     */
    private function namesFor(Tcg $tcg): array
    {
        return match ($tcg) {
            Tcg::Pokemon => ['Charizard ex 223', 'Umbreon VMAX Alt Art', 'Pikachu VMAX', 'Gengar VMAX', 'Rayquaza VMAX'],
            Tcg::OnePiece => ['Monkey D. Luffy Leader', 'Shanks Parallel', 'Boa Hancock SP', 'Nami Special'],
            Tcg::Riftbound => ['Jinx Alt Art', 'Ahri Champion', 'Yasuo Rare'],
            Tcg::Magic => ['Black Lotus', 'Lightning Bolt', 'Ragavan, Nimble Pilferer', 'Sheoldred the Apocalypse'],
            Tcg::Lorcana => ['Elsa Spirit of Winter', 'Mickey Mouse Brave Little Tailor', 'Stitch Rock Star'],
            Tcg::Gundam => ['RX-78-2 Gundam', 'Unicorn Gundam', 'Strike Freedom Gundam'],
            Tcg::YuGiOh => ['Blue-Eyes White Dragon', 'Dark Magician', 'Ash Blossom & Joyous Spring'],
            Tcg::Sports => ['Shohei Ohtani Rookie', 'Wayne Gretzky Upper Deck', 'Michael Jordan Fleer'],
            Tcg::Other => ['Promotional Prototype', 'Custom Artwork Card'],
        };
    }
}
