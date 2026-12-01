<?php

use App\Enums\EstimateStatus;
use App\Models\Estimate;
use App\Models\EstimateItem;
use App\Models\User;
use App\Notifications\Estimates\EstimatePublished;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

test('staff can publish a DM estimate and collect a follow-up email when the customer approves it', function () {
    Notification::fake();
    $user = User::factory()->create();
    $team = $user->currentTeam;
    $this->actingAs($user)->post(route('estimates.store', $team), [
        'customer_name' => '@cardcollector',
        'service_waiver_id' => null,
    ])->assertSessionHasNoErrors();
    $estimate = Estimate::query()->sole();
    $item = EstimateItem::factory()->for($estimate)->create(['fee_cents' => 2500]);

    $this->post(route('estimates.send', [$team, $estimate]))->assertSessionHasErrors('estimate');
    expect($estimate->fresh()->status)->toBe(EstimateStatus::Draft);
    $this->get(route('estimate.show', $estimate))->assertNotFound();

    $this->post(route('estimates.publish', [$team, $estimate]))->assertSessionHasNoErrors();
    $publishedAt = $estimate->fresh()->published_at;
    $this->travel(1)->hour();
    $this->post(route('estimates.publish', [$team, $estimate]))->assertSessionHasNoErrors();
    Notification::assertNothingSent();
    expect($estimate->fresh()->published_at->equalTo($publishedAt))->toBeTrue();
    $this->assertDatabaseEmpty('service_waivers');
    $this->assertDatabaseEmpty('customers');

    auth()->logout();
    $this->get(route('estimate.show', $estimate))->assertInertia(fn (Assert $page) => $page
        ->where('canRespond', true)->where('estimate.customerEmail', null)
        ->where('estimate.items.0.feeCents', 2500));

    $approval = ['accepted' => true, 'signer_name' => 'Alex Smith', 'decisions' => [['id' => $item->id, 'decision' => 'approved']]];
    $this->post(route('estimate.respond', $estimate), $approval)->assertSessionHasErrors('customer_email');
    $this->post(route('estimate.respond', $estimate), [...$approval, 'customer_email' => 'invalid'])->assertSessionHasErrors('customer_email');
    expect($item->fresh()->decision)->toBeNull();
    $this->post(route('estimate.respond', $estimate), [...$approval, 'customer_email' => 'alex@example.com'])
        ->assertRedirect(route('estimate.show', $estimate))->assertSessionHasNoErrors();
    expect($estimate->fresh())->status->toBe(EstimateStatus::Responded)->customer_email->toBe('alex@example.com')
        ->service_waiver_id->toBeNull()->approved_subtotal_cents->toBe(2500);
});

test('declining every card on a DM estimate requires a valid customer email', function () {
    Notification::fake();
    $team = User::factory()->create()->currentTeam;
    $estimate = Estimate::factory()->for($team)->sent()->create(['service_waiver_id' => null, 'customer_email' => null]);
    $item = EstimateItem::factory()->for($estimate)->create();
    $decline = [
        'accepted' => true, 'signer_name' => 'Alex Smith',
        'decisions' => [['id' => $item->id, 'decision' => 'declined']],
    ];

    $this->post(route('estimate.respond', $estimate), $decline)->assertSessionHasErrors('customer_email');
    $this->post(route('estimate.respond', $estimate), [...$decline, 'customer_email' => 'invalid'])->assertSessionHasErrors('customer_email');
    expect($estimate->fresh())->status->toBe(EstimateStatus::Sent)->customer_email->toBeNull();
    expect($item->fresh()->decision)->toBeNull();
    Notification::assertNothingSent();

    $this->post(route('estimate.respond', $estimate), [...$decline, 'customer_email' => 'alex@example.com'])
        ->assertRedirect($estimate->customerUrl())->assertSessionHasNoErrors();
    expect($estimate->fresh())->status->toBe(EstimateStatus::Responded)->customer_email->toBe('alex@example.com');
    expect($item->fresh()->decision->value)->toBe('declined');
    $this->assertDatabaseEmpty('service_waivers');
});

test('link publication preserves an email recipient and does not send an email', function () {
    Notification::fake();
    $user = User::factory()->create();
    $estimate = Estimate::factory()->for($user->currentTeam)->create(['service_waiver_id' => null, 'customer_email' => 'original@example.org']);
    $item = EstimateItem::factory()->for($estimate)->create();
    $this->actingAs($user)->post(route('estimates.publish', [$user->currentTeam, $estimate]))->assertSessionHasNoErrors();
    Notification::assertNothingSent();
    $this->post(route('estimates.send', [$user->currentTeam, $estimate]))->assertSessionHasNoErrors();
    Notification::assertSentOnDemand(EstimatePublished::class);
    auth()->logout();
    $this->post(route('estimate.respond', $estimate), [
        'accepted' => true, 'signer_name' => 'Alex Smith', 'customer_email' => 'different@example.org',
        'decisions' => [['id' => $item->id, 'decision' => 'approved']],
    ])->assertSessionHasNoErrors();
    expect($estimate->fresh()->customer_email)->toBe('original@example.org');
});
