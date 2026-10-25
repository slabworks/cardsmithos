<?php

use App\Enums\EstimateStatus;
use App\Models\Estimate;
use App\Models\EstimateItem;
use App\Models\User;
use App\Notifications\Estimates\EstimateResponded;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

test('customers see the sent itemized estimate', function () {
    $estimate = Estimate::factory()->sent()->create([
        'customer_name' => 'Alex Morgan',
        'tax_basis_points' => 1300,
    ]);
    EstimateItem::factory()->for($estimate)->create([
        'name' => 'Charizard',
        'fee_cents' => 6500,
    ]);

    $this->get($estimate->customerUrl())
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('portal/estimate')
            ->where('estimate.items.0.name', 'Charizard')
            ->where('estimate.items.0.feeCents', 6500)
            ->where('estimate.customerName', 'Alex Morgan')
            ->where('canRespond', true)
            ->missing('estimate.signer_ip'));
});

test('a customer can approve some cards and decline the rest', function () {
    Notification::fake();
    $user = User::factory()->create();
    $estimate = Estimate::factory()->for($user->currentTeam)->sent()->create([
        'user_id' => $user->id,
        'tax_basis_points' => 1300,
    ]);
    $approved = EstimateItem::factory()->for($estimate)->create(['name' => 'Charizard', 'fee_cents' => 6500]);
    $declined = EstimateItem::factory()->for($estimate)->create(['name' => 'Blastoise', 'fee_cents' => 3000, 'position' => 2]);

    $this->post(route('estimate.respond', $estimate), [
        'signer_name' => 'Alex Morgan',
        'accepted' => true,
        'customer_note' => 'Please keep the sleeve.',
        'decisions' => [
            ['id' => $approved->id, 'decision' => 'approved'],
            ['id' => $declined->id, 'decision' => 'declined'],
        ],
    ])->assertSessionHasNoErrors()->assertRedirect($estimate->customerUrl());

    $estimate->refresh();

    expect($estimate->status)->toBe(EstimateStatus::Responded)
        ->and($estimate->signer_name)->toBe('Alex Morgan')
        ->and($estimate->customer_note)->toBe('Please keep the sleeve.')
        ->and($estimate->approved_subtotal_cents)->toBe(6500)
        ->and($estimate->approved_tax_cents)->toBe(845)
        ->and($estimate->approved_total_cents)->toBe(7345);
    expect($approved->fresh()->decision->value)->toBe('approved');
    expect($declined->fresh()->decision->value)->toBe('declined');
    Notification::assertSentTo($user, EstimateResponded::class);

    $this->post(route('estimate.respond', $estimate), [
        'signer_name' => 'Someone Else',
        'accepted' => true,
        'decisions' => [
            ['id' => $approved->id, 'decision' => 'declined'],
            ['id' => $declined->id, 'decision' => 'approved'],
        ],
    ])->assertRedirect();

    expect($estimate->fresh()->signer_name)->toBe('Alex Morgan')
        ->and($estimate->fresh()->approved_total_cents)->toBe(7345);
});

test('drafts and expired estimates are not open for a new response', function () {
    $draft = Estimate::factory()->create();
    EstimateItem::factory()->for($draft)->create();

    $this->get($draft->customerUrl())->assertNotFound();

    $expired = Estimate::factory()->sent()->create(['expires_at' => now()->subMinute()]);
    $item = EstimateItem::factory()->for($expired)->create();

    $this->get($expired->customerUrl())
        ->assertInertia(fn (Assert $page) => $page->where('canRespond', false));

    $this->post(route('estimate.respond', $expired), [
        'signer_name' => 'Alex Morgan',
        'accepted' => true,
        'decisions' => [['id' => $item->id, 'decision' => 'approved']],
    ])->assertSessionHasErrors('estimate');

    expect($expired->fresh()->responded_at)->toBeNull();
});

test('a response has to cover every card', function () {
    $estimate = Estimate::factory()->sent()->create();
    $first = EstimateItem::factory()->for($estimate)->create();
    EstimateItem::factory()->for($estimate)->create(['position' => 2]);

    $this->post(route('estimate.respond', $estimate), [
        'signer_name' => 'Alex Morgan',
        'accepted' => true,
        'decisions' => [['id' => $first->id, 'decision' => 'approved']],
    ])->assertSessionHasErrors('decisions');

    expect($estimate->fresh()->status)->toBe(EstimateStatus::Sent);
});
