<?php

namespace Database\Factories;

use App\Models\Team;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Team>
 */
class TeamFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->unique()->company();

        return [
            'name' => $name,
            'slug' => Str::slug($name),
            'is_personal' => false,
            'trial_ends_at' => now()->addDays(config('cardsmithos.billing.trial_days')),
        ];
    }

    /**
     * Indicate that the team's card-free trial has lapsed with no subscription.
     */
    public function trialExpired(): static
    {
        return $this->state(fn (array $attributes) => [
            'trial_ends_at' => now()->subDay(),
        ]);
    }

    /**
     * Indicate that the team has an active Stripe subscription.
     */
    public function subscribed(): static
    {
        return $this->trialExpired()->afterCreating(function (Team $team) {
            $team->subscriptions()->create([
                'type' => 'default',
                'stripe_id' => 'sub_'.Str::random(14),
                'stripe_status' => 'active',
                'stripe_price' => config('cardsmithos.billing.price_id'),
                'quantity' => 1,
            ]);
        });
    }

    /**
     * Indicate that the team's subscription has lapsed.
     */
    public function subscriptionCanceled(): static
    {
        return $this->trialExpired()->afterCreating(function (Team $team) {
            $team->subscriptions()->create([
                'type' => 'default',
                'stripe_id' => 'sub_'.Str::random(14),
                'stripe_status' => 'canceled',
                'stripe_price' => config('cardsmithos.billing.price_id'),
                'quantity' => 1,
                'ends_at' => now()->subDay(),
            ]);
        });
    }

    /**
     * Indicate that the team is a personal team.
     */
    public function personal(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_personal' => true,
        ]);
    }

    /**
     * Indicate that the team has been deleted.
     */
    public function trashed(): static
    {
        return $this->state(fn (array $attributes) => [
            'deleted_at' => now(),
        ]);
    }
}
