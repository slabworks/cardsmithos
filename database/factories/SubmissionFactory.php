<?php

namespace Database\Factories;

use App\Enums\SubmissionStatus;
use App\Models\Customer;
use App\Models\ServiceWaiver;
use App\Models\Submission;
use App\Models\Team;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Model;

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
     * Attach an unsigned waiver, as the app does on creation.
     */
    public function withWaiver(): static
    {
        return $this->has(ServiceWaiver::factory()->state(fn (array $attributes, ?Model $submission) => [
            'team_id' => $submission instanceof Submission ? $submission->team_id : $attributes['team_id'],
        ]), 'waiver');
    }

    /**
     * Attach a signed waiver so work may start.
     */
    public function withSignedWaiver(): static
    {
        return $this->has(ServiceWaiver::factory()->signed()->state(fn (array $attributes, ?Model $submission) => [
            'team_id' => $submission instanceof Submission ? $submission->team_id : $attributes['team_id'],
        ]), 'waiver');
    }

    /**
     * Attach an expired unsigned waiver.
     */
    public function withExpiredWaiver(): static
    {
        return $this->has(ServiceWaiver::factory()->expired()->state(fn (array $attributes, ?Model $submission) => [
            'team_id' => $submission instanceof Submission ? $submission->team_id : $attributes['team_id'],
        ]), 'waiver');
    }
}
