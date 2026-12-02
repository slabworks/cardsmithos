<?php

use App\Models\Card;
use App\Models\Submission;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('a teammate can add complete reopen and remove a repair step', function () {
    $user = User::factory()->create();
    $submission = Submission::factory()->for($user->currentTeam)->create();
    $card = Card::factory()->for($submission)->create();
    $base = [$user->currentTeam, $submission, $card];

    $this->actingAs($user)->post(route('submissions.cards.repair-steps.store', $base), ['description' => 'Fix Top Left Edge Lift'])->assertRedirect();
    $step = $card->repairSteps()->sole();
    expect($step->description)->toBe('Fix Top Left Edge Lift');

    $this->get(route('submissions.cards.edit', $base))->assertInertia(fn (Assert $page) => $page->where('card.repairSteps.0.description', 'Fix Top Left Edge Lift'));
    $this->patch(route('submissions.cards.repair-steps.update', [...$base, $step]), ['completed' => true])->assertRedirect();
    expect($step->fresh()->completed_at)->not->toBeNull();
    $this->patch(route('submissions.cards.repair-steps.update', [...$base, $step]), ['completed' => false])->assertRedirect();
    expect($step->fresh()->completed_at)->toBeNull();
    $this->delete(route('submissions.cards.repair-steps.destroy', [...$base, $step]))->assertRedirect();
    $this->assertModelMissing($step);
});

test('repair steps validate descriptions and cannot cross cards or teams', function () {
    $user = User::factory()->create();
    $submission = Submission::factory()->for($user->currentTeam)->create();
    $card = Card::factory()->for($submission)->create();
    $other = Card::factory()->for($submission)->create();
    $step = $other->repairSteps()->create(['description' => 'Other card']);

    $this->actingAs($user)->post(route('submissions.cards.repair-steps.store', [$user->currentTeam, $submission, $card]), ['description' => ''])->assertSessionHasErrors('description');
    $this->patch(route('submissions.cards.repair-steps.update', [$user->currentTeam, $submission, $card, $step]), ['completed' => true])->assertNotFound();
    $this->delete(route('submissions.cards.repair-steps.destroy', [$user->currentTeam, $submission, $card, $step]))->assertNotFound();
    $foreign = Submission::factory()->create();
    $foreignCard = Card::factory()->for($foreign)->create();
    $this->post(route('submissions.cards.repair-steps.store', [$foreign->team, $foreign, $foreignCard]), ['description' => 'No'])->assertForbidden();
    expect($foreignCard->repairSteps()->count())->toBe(0);
});

test('retrying a completed repair step preserves the time it was finished', function () {
    $this->freezeSecond();
    $user = User::factory()->create();
    $submission = Submission::factory()->for($user->currentTeam)->create();
    $card = Card::factory()->for($submission)->create();
    $step = $card->repairSteps()->create(['description' => 'Repair the lifted edge']);
    $url = route('submissions.cards.repair-steps.update', [$user->currentTeam, $submission, $card, $step]);
    $finishedAt = now();

    $this->actingAs($user)->patch($url, ['completed' => true])->assertRedirect();
    $this->travel(10)->minutes();
    $this->patch($url, ['completed' => true])->assertRedirect();

    expect($step->refresh()->completed_at->equalTo($finishedAt))->toBeTrue();

    $this->patch($url, ['completed' => false])->assertRedirect();
    $this->patch($url, ['completed' => true])->assertRedirect();

    expect($step->refresh()->completed_at->equalTo(now()))->toBeTrue();
});
