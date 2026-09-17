<?php

use App\Models\Submission;
use App\Models\User;

test('a teammate can issue a new portal link and the old one stops working', function () {
    $user = User::factory()->create();
    $submission = Submission::factory()->for($user->currentTeam)->create();
    $oldUrl = $submission->portalUrl();

    $this->actingAs($user)
        ->from(route('submissions.show', [$user->currentTeam, $submission]))
        ->post(route('submissions.portal-link.store', [$user->currentTeam, $submission]))
        ->assertRedirect(route('submissions.show', [$user->currentTeam, $submission]));

    $submission->refresh();

    expect($submission->portalUrl())->not->toBe($oldUrl)
        ->and($submission->portal_token)->toHaveLength(40);

    $this->get($oldUrl)->assertNotFound();
    $this->get($submission->portalUrl())->assertOk();
});

test('a guest cannot issue a new portal link', function () {
    $submission = Submission::factory()->create();
    $token = $submission->portal_token;

    $this->post(route('submissions.portal-link.store', [$submission->team, $submission]))
        ->assertRedirect(route('login'));

    expect($submission->fresh()->portal_token)->toBe($token);
});

test('a submission from another shop cannot have its portal link reissued', function () {
    $user = User::factory()->create();
    $foreign = Submission::factory()->create();
    $token = $foreign->portal_token;

    $this->actingAs($user)
        ->post(route('submissions.portal-link.store', [$user->currentTeam, $foreign]))
        ->assertNotFound();

    expect($foreign->fresh()->portal_token)->toBe($token);
});
