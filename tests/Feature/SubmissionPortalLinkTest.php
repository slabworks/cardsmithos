<?php

use App\Models\Customer;
use App\Models\Submission;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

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

test('transferring a submission revokes the previous customer link and gives the new customer a working portal', function () {
    $user = User::factory()->create();
    $team = $user->currentTeam;
    $submission = Submission::factory()->for($team)->create();
    $newCustomer = Customer::factory()->for($team)->create();
    $originalUrl = $submission->portalUrl();

    $this->actingAs($user)
        ->patch(route('submissions.update', [$team, $submission]), ['customer_id' => $newCustomer->id])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    auth()->logout();
    $this->get($originalUrl)->assertNotFound();
    $this->get($submission->refresh()->portalUrl())
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('submission.id', $submission->id)
            ->where('customer.name', $newCustomer->name));
});

test('saving submission details for the same customer keeps their shared link working', function () {
    $user = User::factory()->create();
    $team = $user->currentTeam;
    $submission = Submission::factory()->for($team)->create();
    $sharedUrl = $submission->portalUrl();

    $this->actingAs($user)
        ->patch(route('submissions.update', [$team, $submission]), [
            'customer_id' => $submission->customer_id,
            'notes' => 'Packaging received.',
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $this->assertDatabaseHas('submissions', ['id' => $submission->id, 'notes' => 'Packaging received.']);
    auth()->logout();
    $this->get($sharedUrl)->assertOk();
});
