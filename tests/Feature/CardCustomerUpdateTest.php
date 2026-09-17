<?php

use App\Enums\CustomerCardStatus;
use App\Models\Card;
use App\Models\Submission;
use App\Models\User;

test('a teammate can update the customer-facing section of a card', function () {
    $user = User::factory()->create();
    $team = $user->currentTeam;
    $submission = Submission::factory()->for($team)->withSignedWaiver()->create();
    $card = Card::factory()->for($submission)->create();

    $this->actingAs($user)
        ->from(route('submissions.show', [$team, $submission]))
        ->patch(route('submissions.cards.update', [$team, $submission, $card]), [
            'name' => $card->name,
            'tcg' => $card->tcg->value,
            'rate_type' => $card->rate_type->value,
            'customer_status' => 'needs_discussion',
            'customer_steps_taken' => "Received the card.\nPhotographed the split.",
            'customer_discussion' => 'The back is lifting. Stop or continue?',
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('submissions.show', [$team, $submission]));

    $card->refresh()->load('customerUpdate');

    expect($card->customerUpdate->status)->toBe(CustomerCardStatus::NeedsDiscussion)
        ->and($card->customerUpdate->steps_taken)->toBe("Received the card.\nPhotographed the split.")
        ->and($card->customerUpdate->discussion)->toBe('The back is lifting. Stop or continue?')
        ->and($card->customerUpdate->steps())->toBe(['Received the card.', 'Photographed the split.']);
});

test('customer-facing fields are validated', function () {
    $user = User::factory()->create();
    $submission = Submission::factory()->for($user->currentTeam)->withSignedWaiver()->create();
    $card = Card::factory()->for($submission)->create();

    $this->actingAs($user)
        ->patch(route('submissions.cards.update', [$user->currentTeam, $submission, $card]), [
            'name' => $card->name,
            'tcg' => $card->tcg->value,
            'rate_type' => $card->rate_type->value,
            'customer_status' => 'shipped',
            'customer_steps_taken' => str_repeat('x', 10001),
        ])
        ->assertSessionHasErrors(['customer_status', 'customer_steps_taken']);
});

test('a guest is redirected away from customer-facing updates', function () {
    $submission = Submission::factory()->withSignedWaiver()->create();
    $card = Card::factory()->for($submission)->create();

    $this->patch(route('submissions.cards.update', [$submission->team, $submission, $card]), [
        'name' => $card->name,
        'tcg' => $card->tcg->value,
        'rate_type' => $card->rate_type->value,
        'customer_status' => 'completed',
    ])->assertRedirect();

    expect($card->fresh()->customerUpdate->status)->toBe(CustomerCardStatus::Pending);
});

test('a card from another shop cannot have its portal section updated', function () {
    $user = User::factory()->create();
    $foreign = Submission::factory()->withSignedWaiver()->create();
    $card = Card::factory()->for($foreign)->create();

    $this->actingAs($user)
        ->patch(route('submissions.cards.update', [$user->currentTeam, $foreign, $card]), [
            'name' => 'Hijack',
            'tcg' => 'other',
            'rate_type' => 'flat',
            'customer_discussion' => 'seen',
        ])
        ->assertNotFound();

    expect($card->fresh()->customerUpdate->discussion)->toBeNull();
});

test('adding a card creates a customer-facing record for the portal', function () {
    $user = User::factory()->create();
    $submission = Submission::factory()->for($user->currentTeam)->withWaiver()->create();

    $this->actingAs($user)
        ->post(route('submissions.cards.store', [$user->currentTeam, $submission]), [
            'name' => 'Pikachu',
            'tcg' => 'pokemon',
            'rate_type' => 'flat',
        ])
        ->assertSessionHasNoErrors();

    $card = $submission->cards()->firstOrFail();

    expect($card->customerUpdate)->not->toBeNull()
        ->and($card->customerUpdate->status)->toBe(CustomerCardStatus::Pending);
});
