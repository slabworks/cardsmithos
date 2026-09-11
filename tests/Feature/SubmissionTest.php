<?php

use App\Enums\SubmissionStatus;
use App\Models\Customer;
use App\Models\Submission;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('a teammate sees only their shop submissions and can filter by status', function () {
    $user = User::factory()->create();
    $team = $user->currentTeam;
    Submission::factory()->for($team)->create();
    Submission::factory()->for($team)->status(SubmissionStatus::Complete)->create();
    Submission::factory()->create();

    $this->actingAs($user)
        ->get(route('submissions.index', $team))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('submissions/index')
            ->has('submissions.data', 2));

    $this->actingAs($user)
        ->get(route('submissions.index', [$team, 'status' => 'complete']))
        ->assertInertia(fn (Assert $page) => $page
            ->has('submissions.data', 1)
            ->where('submissions.data.0.status', 'complete')
            ->where('filters.status', 'complete'));
});

test('creating a submission also issues an unsigned waiver', function () {
    $user = User::factory()->create();
    $team = $user->currentTeam;
    $customer = Customer::factory()->for($team)->create();

    $response = $this->actingAs($user)
        ->post(route('submissions.store', $team), [
            'customer_id' => $customer->id,
            'notes' => 'Three creased Charizards.',
        ]);

    $submission = Submission::query()->firstOrFail();

    $response->assertRedirect(route('submissions.show', [$team, $submission]));

    expect($submission->team_id)->toBe($team->id)
        ->and($submission->user_id)->toBe($user->id)
        ->and($submission->status)->toBe(SubmissionStatus::Pending)
        ->and($submission->waiver)->not->toBeNull()
        ->and($submission->waiver->isSigned())->toBeFalse()
        ->and($submission->waiver->team_id)->toBe($team->id)
        ->and($submission->waiver->expires_at->isSameDay(now()->addDays(config('cardsmithos.waiver.expiration_days'))))->toBeTrue();
});

test('a submission cannot be created for another shop customer', function () {
    $user = User::factory()->create();
    $foreignCustomer = Customer::factory()->create();

    $this->actingAs($user)
        ->post(route('submissions.store', $user->currentTeam), ['customer_id' => $foreignCustomer->id])
        ->assertSessionHasErrors('customer_id');

    expect(Submission::query()->count())->toBe(0);
});

test('the submission page includes cards, payments, shipments, waiver, and totals', function () {
    $user = User::factory()->create();
    $team = $user->currentTeam;
    $submission = Submission::factory()->for($team)->withWaiver()->create();
    $submission->cards()->create(['name' => 'Pikachu', 'tcg' => 'pokemon', 'rate_type' => 'flat', 'estimated_fee' => '40.00', 'fee_is_manual' => true]);
    $submission->payments()->create(['amount' => '15.00', 'paid_at' => now()->toDateString(), 'method' => 'cash']);
    $submission->shipments()->create(['direction' => 'outbound', 'amount' => '10.00']);

    $this->actingAs($user)
        ->get(route('submissions.show', [$team, $submission]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('submissions/show')
            ->where('submission.id', $submission->id)
            ->has('cards', 1)
            ->has('payments', 1)
            ->has('shipments', 1)
            ->where('waiver.isSigned', false)
            ->where('waiver.signingUrl', fn (string $url) => str_contains($url, '/waiver/') && str_contains($url, 'signature='))
            ->where('totals.fees', '40.00')
            ->where('totals.shipping', '10.00')
            ->where('totals.paid', '15.00')
            ->where('totals.balance', '35.00'));
});

test('a submission cannot move into progress until the waiver is signed', function () {
    $user = User::factory()->create();
    $submission = Submission::factory()->for($user->currentTeam)->withWaiver()->create();

    $this->actingAs($user)
        ->patch(route('submissions.update', [$user->currentTeam, $submission]), ['status' => 'in_progress'])
        ->assertSessionHasErrors('status');

    expect($submission->fresh()->status)->toBe(SubmissionStatus::Pending);
});

test('a submission can move into progress once the waiver is signed', function () {
    $user = User::factory()->create();
    $submission = Submission::factory()->for($user->currentTeam)->withSignedWaiver()->create();

    $this->actingAs($user)
        ->patch(route('submissions.update', [$user->currentTeam, $submission]), ['status' => 'in_progress', 'notes' => 'Started.'])
        ->assertSessionHasNoErrors();

    $submission->refresh();

    expect($submission->status)->toBe(SubmissionStatus::InProgress)
        ->and($submission->notes)->toBe('Started.');
});

test('a submission can be cancelled without a signed waiver', function () {
    $user = User::factory()->create();
    $submission = Submission::factory()->for($user->currentTeam)->withWaiver()->create();

    $this->actingAs($user)
        ->patch(route('submissions.update', [$user->currentTeam, $submission]), ['status' => 'cancelled'])
        ->assertSessionHasNoErrors();

    expect($submission->fresh()->status)->toBe(SubmissionStatus::Cancelled);
});

test('a teammate can delete a submission and its children go with it', function () {
    $user = User::factory()->create();
    $submission = Submission::factory()->for($user->currentTeam)->withWaiver()->create();
    $card = $submission->cards()->create(['name' => 'Pikachu', 'tcg' => 'pokemon', 'rate_type' => 'flat']);

    $this->actingAs($user)
        ->delete(route('submissions.destroy', [$user->currentTeam, $submission]))
        ->assertRedirect(route('submissions.index', $user->currentTeam));

    $this->assertModelMissing($submission);
    $this->assertModelMissing($card);
    $this->assertDatabaseMissing('service_waivers', ['submission_id' => $submission->id]);
});

test('a submission from another shop is not found through this shop', function () {
    $user = User::factory()->create();
    $foreign = Submission::factory()->create();

    $this->actingAs($user)
        ->get(route('submissions.show', [$user->currentTeam, $foreign]))
        ->assertNotFound();

    $this->actingAs($user)
        ->delete(route('submissions.destroy', [$user->currentTeam, $foreign]))
        ->assertNotFound();

    $this->assertModelExists($foreign);
});
