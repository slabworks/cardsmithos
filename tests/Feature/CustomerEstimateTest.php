<?php

use App\Enums\EstimateStatus;
use App\Enums\TeamRole;
use App\Models\Estimate;
use App\Models\EstimateItem;
use App\Models\User;
use App\Notifications\Estimates\EstimateResponded;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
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

test('an approval containing a card from a different quote records no decisions or contact details', function () {
    Notification::fake();
    $team = User::factory()->create()->currentTeam;
    $quotes = Estimate::factory()->for($team)->sent()->state(['service_waiver_id' => null, 'customer_email' => null]);
    $estimate = $quotes->create();
    [$first, $second] = EstimateItem::factory()->for($estimate)->count(2)->create();
    $other = EstimateItem::factory()->for($quotes)->create();

    $this->post(route('estimate.respond', $estimate), [
        'signer_name' => 'Alex Morgan',
        'customer_email' => 'alex@example.com',
        'accepted' => true,
        'decisions' => [
            ['id' => $first->id, 'decision' => 'approved'],
            ['id' => $other->id, 'decision' => 'declined'],
        ],
    ])->assertSessionHasErrors(['decisions' => 'Approve or decline every card in this estimate.']);

    expect($estimate->fresh())->status->toBe(EstimateStatus::Sent)->customer_email->toBeNull()->responded_at->toBeNull();
    foreach ([$first, $second, $other] as $card) {
        expect($card->fresh()->decision)->toBeNull();
    }
    Notification::assertNothingSent();
});

test('tax rounds once on the approved subtotal when it falls on a half cent', function () {
    $estimate = Estimate::factory()->sent()->create(['tax_basis_points' => 500]);
    [$first, $second] = EstimateItem::factory()->for($estimate)->count(2)->create(['fee_cents' => 1005]);
    $declined = EstimateItem::factory()->for($estimate)->create(['fee_cents' => 5000]);

    $this->post(route('estimate.respond', $estimate), [
        'signer_name' => 'Alex Morgan',
        'accepted' => true,
        'decisions' => [
            ['id' => $second->id, 'decision' => 'approved'],
            ['id' => $declined->id, 'decision' => 'declined'],
            ['id' => $first->id, 'decision' => 'approved'],
        ],
    ])->assertSessionHasNoErrors()->assertRedirect($estimate->customerUrl());

    $this->get($estimate->customerUrl())->assertInertia(fn (Assert $page) => $page
        ->where('estimate.approvedTotals.subtotal', 2010)
        ->where('estimate.approvedTotals.tax', 101)
        ->where('estimate.approvedTotals.total', 2111));
});

test('the shop owner gets one approval notice when the estimate creator has left the shop', function () {
    Notification::fake();
    $owner = User::factory()->create();
    $formerMember = User::factory()->create();
    $estimate = Estimate::factory()->for($owner->currentTeam)->sent()->create([
        'service_waiver_id' => null,
        'user_id' => $formerMember->id,
    ]);
    $item = EstimateItem::factory()->for($estimate)->create();
    $approval = [
        'signer_name' => 'Alex Morgan',
        'accepted' => true,
        'decisions' => [['id' => $item->id, 'decision' => 'approved']],
    ];

    $this->post(route('estimate.respond', $estimate), $approval)->assertSessionHasNoErrors();
    $this->post(route('estimate.respond', $estimate), $approval)->assertSessionHasNoErrors();

    Notification::assertSentToTimes($owner, EstimateResponded::class, 1);
    Notification::assertNotSentTo($formerMember, EstimateResponded::class);
    expect($estimate->fresh()->status)->toBe(EstimateStatus::Responded);
});

test('a queued customer decision reaches the estimate creator only while they still belong to the shop', function (bool $leavesShop) {
    Queue::fake([SendQueuedNotifications::class]);
    $team = User::factory()->create()->currentTeam;
    $creator = User::factory()->create();
    $team->members()->attach($creator, ['role' => TeamRole::Member->value]);
    $estimate = Estimate::factory()->for($team)->sent()->create(['service_waiver_id' => null, 'user_id' => $creator->id]);
    $item = EstimateItem::factory()->for($estimate)->create();

    $this->post(route('estimate.respond', $estimate), [
        'signer_name' => 'Alex Morgan',
        'accepted' => true,
        'decisions' => [['id' => $item->id, 'decision' => 'approved']],
    ])->assertSessionHasNoErrors();

    if ($leavesShop) {
        $team->members()->detach($creator);
    }
    Queue::pushed(SendQueuedNotifications::class)->sole()->handle(app(ChannelManager::class));

    $messages = Mail::mailer('array')->getSymfonyTransport()->messages();
    if ($leavesShop) {
        expect($messages)->toBeEmpty();
    } else {
        expect($messages->sole()->getOriginalMessage()->getTo()[0]->getAddress())->toBe($creator->email);
    }
})->with(['current teammate' => false, 'membership removed before delivery' => true]);
