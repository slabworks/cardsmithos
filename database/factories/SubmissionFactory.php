<?php

namespace Database\Factories;

use App\Enums\SubmissionStatus;
use App\Models\Customer;
use App\Models\ServiceWaiver;
use App\Models\Submission;
use App\Models\Team;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Submission>
 */
class SubmissionFactory extends Factory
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
            'user_id' => null,
            'customer_id' => fn (array $attributes) => Customer::factory()->state(['team_id' => $attributes['team_id']]),
            'status' => SubmissionStatus::Pending,
            'notes' => fake()->optional()->sentence(),
        ];
    }

    public function status(SubmissionStatus $status): static
    {
        return $this->state(fn () => ['status' => $status]);
    }

    /**
     * Attach an unsigned waiver to the submission's customer.
     */
    public function withWaiver(): static
    {
        return $this->afterCreating(function (Submission $submission) {
            ServiceWaiver::factory()->forCustomer($submission->customer)->create();
        });
    }

    /**
     * Attach a signed waiver so work may start.
     */
    public function withSignedWaiver(): static
    {
        return $this->afterCreating(function (Submission $submission) {
            ServiceWaiver::factory()->forCustomer($submission->customer)->signed()->create();
        });
    }

    /**
     * Attach an expired unsigned waiver to the submission's customer.
     */
    public function withExpiredWaiver(): static
    {
        return $this->afterCreating(function (Submission $submission) {
            ServiceWaiver::factory()->forCustomer($submission->customer)->expired()->create();
        });
    }
}
