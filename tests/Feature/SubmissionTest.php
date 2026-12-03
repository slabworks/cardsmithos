<?php

use App\Enums\SubmissionStatus;
use App\Models\BusinessSettings;
use App\Models\Card;
use App\Models\Customer;
use App\Models\Estimate;
use App\Models\Payment;
use App\Models\ServiceWaiver;
use App\Models\Shipment;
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

test('a submission linked to another shop customer is excluded from staff records and printouts', function () {
    $user = User::factory()->create();
    $team = $user->currentTeam;
    $submission = Submission::factory()->for($team)->for(Customer::factory())->create();
    $card = Card::factory()->for($submission)->create();

    $this->actingAs($user);
    $this->get(route('submissions.index', $team))->assertInertia(fn (Assert $page) => $page->has('submissions.data', 0));
    $this->get(route('cards.index', $team))->assertInertia(fn (Assert $page) => $page->has('cards.data', 0));
    $this->get(route('submissions.show', [$team, $submission]))->assertNotFound();
    $this->get(route('submissions.invoice.create', [$team, $submission]))->assertNotFound();
    $this->post(route('cards.identifiers', $team), ['card_ids' => [$card->id]])->assertNotFound();
});

test('deleting a submission preserves a payment with a different shop owner', function () {
    $user = User::factory()->create();
    $submission = Submission::factory()->for($user->currentTeam)->create();
    $payment = Payment::factory()->for(User::factory()->create()->currentTeam)->for($submission)->create();

    $this->actingAs($user)->delete(route('submissions.destroy', [$user->currentTeam, $submission]))->assertConflict();

    $this->assertModelExists($submission);
    $this->assertModelExists($payment);
});

test('the open work queue finds submission numbers, customers, cards and packages within the shop', function () {
    $user = User::factory()->create();
    $team = $user->currentTeam;
    $customer = Customer::factory()->for($team)->create(['name' => 'Erika Green', 'email' => 'erika@celadon.test', 'handle' => '@leaftrainer']);
    $submission = Submission::factory()->for($team)->for($customer)->create();
    Submission::factory()->for($team)->for($customer)->status(SubmissionStatus::Complete)->create();
    $foreign = Submission::factory()->create();

    foreach ([$submission, $foreign] as $work) {
        Card::factory()->for($work)->create(['name' => 'Oddish']);
        Card::factory()->for($work)->create(['name' => 'Gloom']);
        Card::factory()->for($work)->create(['name' => 'Vileplume', 'collector_number' => 'JUN-042']);
        Shipment::factory()->for($work)->create(['tracking_number' => 'TRACK-CELADON']);
    }

    $this->actingAs($user);
    foreach (["#{$submission->id}", 'leaftrainer', 'erika@celadon', 'Erika Green', 'vileplume', 'JUN-042', 'TRACK-CELADON'] as $search) {
        $this->get(route('submissions.index', [$team, 'search' => $search, 'status' => 'open']))
            ->assertInertia(fn (Assert $page) => $page
                ->has('submissions.data', 1)
                ->where('submissions.data.0.id', $submission->id)
                ->where('submissions.data.0.cardNames', ['Oddish', 'Gloom'])
                ->where('submissions.data.0.cardsCount', 3));
    }
});

test('intake finds customers outside its first ten choices and scopes direct selection to the shop', function () {
    $user = User::factory()->create();
    $team = $user->currentTeam;
    Customer::factory()->count(10)->for($team)->create(['name' => 'Earlier Customer']);
    $target = Customer::factory()->for($team)->create(['name' => 'Zoe', 'handle' => '@raretrainer']);
    ServiceWaiver::factory()->forCustomer($target)->signed()->create();
    $foreign = Customer::factory()->create(['handle' => '@raretrainer']);

    $this->actingAs($user)
        ->get(route('submissions.create', [$team, 'customer' => $target->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->has('customers', 10)
            ->where('customers.9.name', 'Earlier Customer')
            ->where('selectedCustomer.id', $target->id)
            ->where('selectedCustomer.hasSignedWaiver', true));

    $this->get(route('submissions.create', [$team, 'search' => 'raretrainer', 'customer' => $foreign->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->has('customers', 1)
            ->where('customers.0.email', $target->email)
            ->where('selectedCustomer', null));
});

test('creating a submission does not issue a waiver', function () {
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
        ->and($submission->hasSignedWaiver())->toBeFalse()
        ->and($customer->fresh()->serviceWaivers)->toHaveCount(0);
});

test('a submission cannot be created for another shop customer', function () {
    $user = User::factory()->create();
    $foreignCustomer = Customer::factory()->create();

    $this->actingAs($user)
        ->post(route('submissions.store', $user->currentTeam), ['customer_id' => $foreignCustomer->id])
        ->assertSessionHasErrors('customer_id');

    expect(Submission::query()->count())->toBe(0);
});

test('intake issues a single waiver per customer across retries and submissions', function () {
    $user = User::factory()->create();
    $team = $user->currentTeam;
    $submission = Submission::factory()->for($team)->create();
    $next = Submission::factory()->for($team)->for($submission->customer)->create();
    $this->actingAs($user);

    foreach ([$submission, $submission, $next] as $work) {
        $this->post(route('submissions.waiver.store', [$team, $work]))
            ->assertRedirect(route('submissions.show', [$team, $work]));
    }

    $waiver = $submission->customer->serviceWaivers()->sole();
    expect($waiver->team_id)->toBe($team->id)->and($waiver->isSigned())->toBeFalse();
    $this->get(route('submissions.show', [$team, $next]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('waiver.id', $waiver->id)
            ->where('waiver.signingUrl', fn ($url) => is_string($url)));

    $this->post(route('submissions.waiver.store', [$team, Submission::factory()->create()]))->assertNotFound();
});

test('staff can load customer transfer choices on demand for a manual submission', function () {
    $user = User::factory()->create();
    $team = $user->currentTeam;
    $submission = Submission::factory()->for($team)->create();
    Customer::factory()->create();

    $this->actingAs($user)->get(route('submissions.show', [$team, $submission]))
        ->assertInertia(fn (Assert $page) => $page
            ->missing('customers')
            ->reloadOnly('customers', fn (Assert $reload) => $reload
                ->has('customers', 1)
                ->where('customers.0.id', $submission->customer_id)));
});

test('the submission page includes cards, payments, shipments, waiver coverage, and totals', function () {
    $user = User::factory()->create();
    $team = $user->currentTeam;
    $submission = Submission::factory()->for($team)->withSignedWaiver()->create();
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
            ->where('submission.waiverSigned', true)
            ->where('waiver.isSigned', true)
            ->where('totals.fees', '40.00')
            ->where('totals.shipping', '10.00')
            ->where('totals.tax', '0.00')
            ->where('totals.taxRate', 0)
            ->where('totals.paid', '15.00')
            ->where('totals.balance', '35.00'));
});

test('intake opens an existing unsigned waiver without unlocking repairs', function () {
    $user = User::factory()->create();
    $submission = Submission::factory()->for($user->currentTeam)->withExpiredWaiver()->create();
    $waiver = ServiceWaiver::factory()->forCustomer($submission->customer)->create();
    ServiceWaiver::factory()->create();

    $this->actingAs($user)->get(route('submissions.show', [$user->currentTeam, $submission]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('submission.waiverSigned', false)
            ->where('waiver.id', $waiver->id)
            ->where('waiver.isExpired', false)
            ->where('sourceEstimateId', null));
});

test('the submission balance includes the shop tax rate when it is set', function () {
    $user = User::factory()->create();
    $team = $user->currentTeam;
    BusinessSettings::factory()->for($team)->withTax(13)->create();
    $submission = Submission::factory()->for($team)->withSignedWaiver()->create();
    $submission->cards()->create(['name' => 'Pikachu', 'tcg' => 'pokemon', 'rate_type' => 'flat', 'estimated_fee' => '40.00', 'fee_is_manual' => true]);
    $submission->payments()->create(['amount' => '15.00', 'paid_at' => now()->toDateString(), 'method' => 'cash']);
    $submission->shipments()->create(['direction' => 'outbound', 'amount' => '10.00']);

    $this->actingAs($user)
        ->get(route('submissions.show', [$team, $submission]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('totals.fees', '40.00')
            ->where('totals.shipping', '10.00')
            ->where('totals.tax', '5.20')
            ->where('totals.taxRate', 13)
            ->where('totals.paid', '15.00')
            ->where('totals.balance', '40.20'));
});

test('a submission from a quote keeps its agreed currency and tax on the balance and invoices', function () {
    $user = User::factory()->create();
    $team = $user->currentTeam;
    BusinessSettings::factory()->for($team)->withTax(13)->create();
    $estimate = Estimate::factory()->for($team)->create(['currency' => 'CAD', 'tax_basis_points' => 625]);
    $submission = Submission::factory()->for($team)->for($estimate)->create();
    $card = $submission->cards()->create(['name' => 'Pikachu', 'tcg' => 'pokemon', 'rate_type' => 'flat', 'estimated_fee' => '40.00', 'fee_is_manual' => true]);

    $this->actingAs($user)->get(route('submissions.show', [$team, $submission]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('sourceEstimateId', $estimate->id)
            ->where('shop.currency', 'CAD')
            ->where('totals.taxRate', 6.25)
            ->where('totals.balance', '42.50'));
    $this->get(route('submissions.cards.edit', [$team, $submission, $card]))
        ->assertInertia(fn (Assert $page) => $page->where('shop.currency', 'CAD'));
    $this->get(route('submissions.invoice.create', [$team, $submission]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('shop.currency', 'CAD')
            ->where('defaults.tax_rate', 6.25)
            ->where('defaults.items.0.unit_price', 40));
    $this->get(route('customers.communications.index', [$team, $submission->customer]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('submissions.0.invoice.currency', 'CAD')
            ->where('submissions.0.invoice.balance', 42.5));
});

test('the customer who approved a quote stays attached to the submission', function () {
    $user = User::factory()->create();
    $team = $user->currentTeam;
    $submission = Submission::factory()->for($team)->for(Estimate::factory()->for($team))->create();
    $other = Customer::factory()->for($team)->create();

    $this->actingAs($user)->patch(route('submissions.update', [$team, $submission]), [
        'customer_id' => $other->id,
    ])->assertSessionHasErrors('customer_id');
    expect($submission->fresh()->customer_id)->toBe($submission->customer_id);
});

test('a submission cannot move into progress until the waiver is signed', function () {
    $user = User::factory()->create();
    $submission = Submission::factory()->for($user->currentTeam)->withWaiver()->create();

    $this->actingAs($user)
        ->patch(route('submissions.update', [$user->currentTeam, $submission]), ['status' => 'in_progress'])
        ->assertSessionHasErrors('status');

    expect($submission->fresh()->status)->toBe(SubmissionStatus::Pending);
});

test('a signed customer waiver covers later submissions', function () {
    $user = User::factory()->create();
    $customer = Customer::factory()->for($user->currentTeam)->create();
    ServiceWaiver::factory()->forCustomer($customer)->signed()->create();
    $submission = Submission::factory()->for($user->currentTeam)->for($customer)->create();

    $this->actingAs($user)
        ->patch(route('submissions.update', [$user->currentTeam, $submission]), ['status' => 'in_progress'])
        ->assertSessionHasNoErrors();

    expect($submission->fresh()->status)->toBe(SubmissionStatus::InProgress);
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

test('an in-progress submission cannot move to a customer without a signed waiver', function () {
    $user = User::factory()->create();
    $team = $user->currentTeam;
    $submission = Submission::factory()->for($team)->withSignedWaiver()->status(SubmissionStatus::InProgress)->create();
    $unsigned = Customer::factory()->for($team)->create();

    $this->actingAs($user)
        ->patch(route('submissions.update', [$team, $submission]), [
            'customer_id' => $unsigned->id,
        ])
        ->assertSessionHasErrors('customer_id');

    expect($submission->fresh())
        ->customer_id->toBe($submission->customer_id)
        ->status->toBe(SubmissionStatus::InProgress);
});

test('a pending submission can move to a customer without a signed waiver', function () {
    $user = User::factory()->create();
    $team = $user->currentTeam;
    $submission = Submission::factory()->for($team)->withWaiver()->create();
    $unsigned = Customer::factory()->for($team)->create();

    $this->actingAs($user)
        ->patch(route('submissions.update', [$team, $submission]), [
            'customer_id' => $unsigned->id,
        ])
        ->assertSessionHasNoErrors();

    expect($submission->fresh()->customer_id)->toBe($unsigned->id);
});

test('an in-progress submission can move to another customer with a signed waiver', function () {
    $user = User::factory()->create();
    $team = $user->currentTeam;
    $submission = Submission::factory()->for($team)->withSignedWaiver()->status(SubmissionStatus::InProgress)->create();
    $signed = Customer::factory()->for($team)->create();
    ServiceWaiver::factory()->forCustomer($signed)->signed()->create();

    $this->actingAs($user)
        ->patch(route('submissions.update', [$team, $submission]), [
            'customer_id' => $signed->id,
        ])
        ->assertSessionHasNoErrors();

    expect($submission->fresh()->customer_id)->toBe($signed->id);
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
    $submission = Submission::factory()->for($user->currentTeam)->withSignedWaiver()->create();
    $card = $submission->cards()->create(['name' => 'Pikachu', 'tcg' => 'pokemon', 'rate_type' => 'flat']);
    $waiver = $submission->customer->serviceWaivers()->first();

    $this->actingAs($user)
        ->delete(route('submissions.destroy', [$user->currentTeam, $submission]))
        ->assertRedirect(route('submissions.index', $user->currentTeam));

    $this->assertModelMissing($submission);
    $this->assertModelMissing($card);
    $this->assertModelExists($waiver);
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

test('intake uses the chosen signed waiver and imports every roster entry including duplicate cards', function () {
    $user = User::factory()->create();
    $team = $user->currentTeam;
    $customer = Customer::factory()->for($team)->create();
    $waiver = ServiceWaiver::factory()->forCustomer($customer)->signed()->create([
        'card_roster' => array_fill(0, 20, ['name' => 'Oddish', 'tcg' => 'pokemon', 'collector_number' => '58']),
    ]);
    ServiceWaiver::factory()->forCustomer($customer)->signed()->create();

    $this->actingAs($user)->get(route('submissions.create', [$team, 'customer' => $customer->id, 'waiver' => $waiver->id]))
        ->assertInertia(fn (Assert $page) => $page->has('waivers', 2)->where('selectedWaiverId', $waiver->id));

    $this->post(route('submissions.store', $team), ['customer_id' => $customer->id, 'waiver_id' => $waiver->id])
        ->assertSessionHasNoErrors();

    $submission = $team->submissions()->sole();
    expect($submission->service_waiver_id)->toBe($waiver->id)
        ->and($submission->cards()->where('name', 'Oddish')->where('tcg', 'pokemon')->where('collector_number', '58')->count())->toBe(20);
});

test('intake rejects unsigned waivers and waivers signed by a different customer', function () {
    $user = User::factory()->create();
    $team = $user->currentTeam;
    $customer = Customer::factory()->for($team)->create();
    $other = Customer::factory()->for($team)->create();
    $this->actingAs($user);
    foreach ([ServiceWaiver::factory()->forCustomer($other)->signed()->create(), ServiceWaiver::factory()->forCustomer($customer)->create()] as $waiver) {
        $this->post(route('submissions.store', $team), ['customer_id' => $customer->id, 'waiver_id' => $waiver->id])
            ->assertSessionHasErrors('waiver_id');
    }
    expect($team->submissions()->count())->toBe(0);
});
