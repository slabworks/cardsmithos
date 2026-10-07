<?php

use App\Enums\PaymentMethod;
use App\Models\Payment;
use App\Models\Submission;
use App\Models\Team;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('a teammate can record a payment', function () {
    $user = User::factory()->create();
    $submission = Submission::factory()->for($user->currentTeam)->withWaiver()->create();

    $this->actingAs($user)
        ->post(route('submissions.payments.store', [$user->currentTeam, $submission]), [
            'amount' => '45.50',
            'paid_at' => '2026-09-01',
            'method' => 'e_transfer',
            'reference' => 'ET-123',
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    $payment = $submission->payments()->firstOrFail();

    expect($payment->amount)->toBe('45.50')
        ->and($payment->method->value)->toBe('e_transfer')
        ->and($payment->paid_at->toDateString())->toBe('2026-09-01');
});

test('payments are validated', function () {
    $user = User::factory()->create();
    $submission = Submission::factory()->for($user->currentTeam)->withWaiver()->create();

    $this->actingAs($user)
        ->post(route('submissions.payments.store', [$user->currentTeam, $submission]), [
            'amount' => '0',
            'paid_at' => 'yesterday-ish',
            'method' => 'crypto',
        ])
        ->assertSessionHasErrors(['amount', 'paid_at', 'method']);
});

test('a teammate can update and delete a payment', function () {
    $user = User::factory()->create();
    $submission = Submission::factory()->for($user->currentTeam)->withWaiver()->create();
    $payment = Payment::factory()->for($submission)->create();

    $this->actingAs($user)
        ->patch(route('submissions.payments.update', [$user->currentTeam, $submission, $payment]), [
            'amount' => '10.00',
            'paid_at' => '2026-09-02',
            'method' => 'cash',
        ])
        ->assertSessionHasNoErrors();

    expect($payment->fresh()->amount)->toBe('10.00');

    $this->actingAs($user)
        ->delete(route('submissions.payments.destroy', [$user->currentTeam, $submission, $payment]))
        ->assertRedirect();

    $this->assertModelMissing($payment);
});

test('a payment from another shop is not found', function () {
    $user = User::factory()->create();
    $foreignSubmission = Submission::factory()->withWaiver()->create();
    $payment = Payment::factory()->for($foreignSubmission)->create();

    $this->actingAs($user)
        ->delete(route('submissions.payments.destroy', [$user->currentTeam, $foreignSubmission, $payment]))
        ->assertNotFound();

    $this->assertModelExists($payment);
});

test('guests are redirected to the login page', function () {
    $team = Team::factory()->create();

    $this->get(route('payments.index', $team))
        ->assertRedirect(route('login'));
});

test('a teammate sees only their shop payments for the current month, with a total and daily chart', function () {
    $this->travelTo('2026-10-07');

    $user = User::factory()->create();
    $team = $user->currentTeam;
    $october = Submission::factory()->for($team)->create();
    $october->customer->update(['name' => 'Alice']);
    $earlier = Submission::factory()->for($team)->create();

    Payment::factory()->for($october)->create([
        'amount' => '10.00',
        'paid_at' => '2026-10-01',
        'method' => PaymentMethod::Cash,
    ]);
    Payment::factory()->for($october)->create([
        'amount' => '20.00',
        'paid_at' => '2026-10-03',
        'method' => PaymentMethod::Card,
        'reference' => 'VISA-1',
    ]);
    Payment::factory()->for($earlier)->create([
        'amount' => '99.00',
        'paid_at' => '2026-09-15',
        'method' => PaymentMethod::Cash,
    ]);
    Payment::factory()->create([
        'amount' => '500.00',
        'paid_at' => '2026-10-03',
    ]);

    $this->actingAs($user)
        ->get(route('payments.index', $team))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('payments/index')
            ->has('payments.data', 2)
            ->where('payments.data.0.amount', '20.00')
            ->where('payments.data.0.customerName', 'Alice')
            ->where('payments.data.0.reference', 'VISA-1')
            ->where('payments.data.1.amount', '10.00')
            ->where('summary.total', '30.00')
            ->where('summary.count', 2)
            ->where('summary.byMethod.0.method', 'card')
            ->where('summary.byMethod.0.total', '20.00')
            ->where('summary.byMethod.1.method', 'cash')
            ->where('summary.byMethod.1.total', '10.00')
            ->where('filters.period', 'this_month')
            ->where('filters.from', '2026-10-01')
            ->where('filters.to', '2026-10-07')
            ->where('series.granularity', 'day')
            ->has('series.points', 7)
            ->where('series.points.0.key', '2026-10-01')
            ->where('series.points.0.total', '10.00')
            ->where('series.points.1.total', '0.00')
            ->where('series.points.2.key', '2026-10-03')
            ->where('series.points.2.total', '20.00'));
});

test('payments can be filtered by method, date range, and customer or reference', function () {
    $user = User::factory()->create();
    $team = $user->currentTeam;
    $alice = Submission::factory()->for($team)->create();
    $alice->customer->update(['name' => 'Alice']);
    $bob = Submission::factory()->for($team)->create();
    $bob->customer->update(['name' => 'Bob']);

    Payment::factory()->for($alice)->create([
        'amount' => '10.00',
        'paid_at' => '2026-03-01',
        'method' => PaymentMethod::Cash,
        'reference' => 'AAA',
    ]);
    Payment::factory()->for($bob)->create([
        'amount' => '40.00',
        'paid_at' => '2026-03-02',
        'method' => PaymentMethod::Card,
    ]);
    Payment::factory()->for($alice)->create([
        'amount' => '5.00',
        'paid_at' => '2026-01-15',
        'method' => PaymentMethod::Cash,
    ]);

    $this->actingAs($user)
        ->get(route('payments.index', [
            $team,
            'period' => 'custom',
            'from' => '2026-03-01',
            'to' => '2026-03-31',
            'method' => 'cash',
            'search' => 'Alice',
        ]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('payments.data', 1)
            ->where('payments.data.0.amount', '10.00')
            ->where('summary.total', '10.00')
            ->where('filters.method', 'cash')
            ->where('filters.search', 'Alice'));

    $this->actingAs($user)
        ->get(route('payments.index', [
            $team,
            'period' => 'custom',
            'from' => '2026-03-01',
            'to' => '2026-03-31',
            'search' => 'AAA',
        ]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('payments.data', 1)
            ->where('payments.data.0.reference', 'AAA'));
});

test('a range longer than two months is charted by month', function () {
    $user = User::factory()->create();
    $team = $user->currentTeam;
    $submission = Submission::factory()->for($team)->create();

    Payment::factory()->for($submission)->create(['amount' => '10.00', 'paid_at' => '2026-01-15']);
    Payment::factory()->for($submission)->create(['amount' => '25.00', 'paid_at' => '2026-03-02']);

    $this->actingAs($user)
        ->get(route('payments.index', [
            $team,
            'period' => 'custom',
            'from' => '2026-01-01',
            'to' => '2026-03-31',
        ]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('series.granularity', 'month')
            ->has('series.points', 3)
            ->where('series.points.0.key', '2026-01')
            ->where('series.points.0.total', '10.00')
            ->where('series.points.1.key', '2026-02')
            ->where('series.points.1.total', '0.00')
            ->where('series.points.2.key', '2026-03')
            ->where('series.points.2.total', '25.00')
            ->where('summary.total', '35.00'));
});

test('payments can be sorted by amount', function () {
    $user = User::factory()->create();
    $team = $user->currentTeam;
    $submission = Submission::factory()->for($team)->create();

    Payment::factory()->for($submission)->create(['amount' => '5.00', 'paid_at' => '2026-04-01']);
    Payment::factory()->for($submission)->create(['amount' => '50.00', 'paid_at' => '2026-04-02']);

    $this->actingAs($user)
        ->get(route('payments.index', [
            $team,
            'period' => 'custom',
            'from' => '2026-04-01',
            'to' => '2026-04-30',
            'sort' => 'amount',
            'direction' => 'desc',
        ]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('payments.data.0.amount', '50.00')
            ->where('payments.data.1.amount', '5.00')
            ->where('filters.sort', 'amount')
            ->where('filters.direction', 'desc'));
});

test('an invalid sort column does not change the date order', function () {
    $user = User::factory()->create();
    $team = $user->currentTeam;
    $submission = Submission::factory()->for($team)->create();

    Payment::factory()->for($submission)->create(['amount' => '5.00', 'paid_at' => '2026-04-01']);
    Payment::factory()->for($submission)->create(['amount' => '50.00', 'paid_at' => '2026-04-02']);

    $this->actingAs($user)
        ->get(route('payments.index', [
            $team,
            'period' => 'custom',
            'from' => '2026-04-01',
            'to' => '2026-04-30',
            'sort' => 'amount);delete',
            'direction' => 'asc;drop',
        ]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters.sort', 'paid_at')
            ->where('filters.direction', 'desc')
            ->where('payments.data.0.amount', '50.00')
            ->where('payments.data.1.amount', '5.00'));
});

test('a reversed custom range is swapped', function () {
    $user = User::factory()->create();
    $team = $user->currentTeam;
    $submission = Submission::factory()->for($team)->create();

    Payment::factory()->for($submission)->create(['amount' => '12.00', 'paid_at' => '2026-03-01']);

    $this->actingAs($user)
        ->get(route('payments.index', [
            $team,
            'period' => 'custom',
            'from' => '2026-03-31',
            'to' => '2026-03-01',
        ]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters.from', '2026-03-01')
            ->where('filters.to', '2026-03-31')
            ->where('summary.total', '12.00'));
});

test('an unusable custom date falls back to the current month', function () {
    $this->travelTo('2026-10-07');

    $user = User::factory()->create();
    $team = $user->currentTeam;
    $submission = Submission::factory()->for($team)->create();

    Payment::factory()->for($submission)->create(['amount' => '8.00', 'paid_at' => '2026-10-02']);
    Payment::factory()->for($submission)->create(['amount' => '80.00', 'paid_at' => '2026-03-02']);

    $this->actingAs($user)
        ->get(route('payments.index', [
            $team,
            'period' => 'custom',
            'from' => 'not-a-date',
            'to' => '2026-02-31',
        ]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters.from', '2026-10-01')
            ->where('filters.to', '2026-10-07')
            ->where('summary.total', '8.00'));
});

test('someone from another shop cannot view its payments', function () {
    $owner = User::factory()->create();
    $intruder = User::factory()->create();

    $this->actingAs($intruder)
        ->get(route('payments.index', $owner->currentTeam))
        ->assertForbidden();
});
