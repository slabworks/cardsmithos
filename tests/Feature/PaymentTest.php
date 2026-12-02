<?php

use App\Enums\PaymentMethod;
use App\Models\Estimate;
use App\Models\Payment;
use App\Models\Submission;
use App\Models\Team;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('a teammate can record a payment', function () {
    $user = User::factory()->create();
    $submission = Submission::factory()->for($user->currentTeam)->withWaiver()->create();
    $otherSubmission = Submission::factory()->create();

    $this->actingAs($user)
        ->post(route('submissions.payments.store', [$user->currentTeam, $submission]), [
            'amount' => '45.50',
            'paid_at' => '2026-09-01',
            'method' => 'e_transfer',
            'reference' => 'ET-123',
            'team_id' => $otherSubmission->team_id,
            'submission_id' => $otherSubmission->id,
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    $payment = $submission->payments()->firstOrFail();

    expect($payment->amount)->toBe('45.50')
        ->and($payment->method->value)->toBe('e_transfer')
        ->and($payment->paid_at->toDateString())->toBe('2026-09-01')
        ->and($payment->submission_id)->toBe($submission->id)
        ->and($payment->team_id)->toBe($user->currentTeam->id);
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

test('payments and currency choices cannot cross shops through inconsistent submission links', function () {
    $user = User::factory()->create();
    $shop = $user->currentTeam;
    $otherShop = Team::factory()->create();
    $otherShop->members()->attach($user, ['role' => 'member']);
    $localQuote = Estimate::factory()->for($shop)->create(['currency' => 'EUR']);
    $otherQuote = Estimate::factory()->for($otherShop)->create(['currency' => 'CAD']);
    $localSubmission = Submission::factory()->for($shop)->for($otherQuote)->create();
    $otherSubmission = Submission::factory()->for($otherShop)->for($localQuote)->create();
    $payment = Payment::factory()->for($localSubmission)->create(['amount' => 20, 'paid_at' => today()]);
    Payment::factory()->for($otherSubmission)->create(['paid_at' => today()]);
    $mismatched = Payment::factory()->for($otherShop)->for($localSubmission)->create(['paid_at' => today()]);

    $this->actingAs($user)->get(route('payments.index', $shop))
        ->assertInertia(fn (Assert $page) => $page
            ->where('currencies', ['USD'])
            ->where('summary.total', '20.00')
            ->has('payments.data', 1)
            ->where('payments.data.0.id', $payment->id));
    $this->get(route('submissions.show', [$shop, $localSubmission]))
        ->assertInertia(fn (Assert $page) => $page->has('payments', 1)->where('payments.0.id', $payment->id));
    $this->delete(route('submissions.payments.destroy', [$shop, $localSubmission, $mismatched]))->assertNotFound();
    $this->delete(route('payments.destroy', [$otherShop, $mismatched]))->assertNotFound();
    $this->assertModelExists($mismatched);
});

test('a teammate can record a one-off payment that is not tied to a submission', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->post(route('payments.store', $user->currentTeam), [
            'amount' => '18.00',
            'paid_at' => '2026-10-02',
            'method' => 'cash',
            'reference' => 'WALK-IN',
            'note' => 'Sleeve sale',
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    $payment = $user->currentTeam->payments()->first();

    expect($payment)->not->toBeNull()
        ->and($payment->submission_id)->toBeNull()
        ->and($payment->team_id)->toBe($user->currentTeam->id)
        ->and($payment->amount)->toBe('18.00')
        ->and($payment->note)->toBe('Sleeve sale');

    $this->actingAs($user)
        ->patch(route('payments.update', [$user->currentTeam, $payment]), [
            'amount' => '20.00',
            'paid_at' => '2026-10-03',
            'method' => 'cash',
            'note' => 'Sleeve and toploader sale',
        ])
        ->assertSessionHasNoErrors();

    expect($payment->fresh()->amount)->toBe('20.00')
        ->and($payment->fresh()->note)->toBe('Sleeve and toploader sale')
        ->and($payment->fresh()->submission_id)->toBeNull();

    $this->actingAs($user)
        ->delete(route('payments.destroy', [$user->currentTeam, $payment]))
        ->assertRedirect();

    $this->assertModelMissing($payment);
});

test('a one-off payment is included in the shop total and hidden from other shops', function () {
    $this->travelTo('2026-10-07');

    $user = User::factory()->create();
    $team = $user->currentTeam;

    Payment::factory()->oneOff()->for($team)->create([
        'amount' => '18.00',
        'paid_at' => '2026-10-02',
        'note' => 'Sleeve sale',
    ]);
    Payment::factory()->oneOff()->create([
        'amount' => '500.00',
        'paid_at' => '2026-10-02',
        'note' => 'Other shop',
    ]);

    $this->actingAs($user)
        ->get(route('payments.index', $team))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('payments.data', 1)
            ->where('payments.data.0.note', 'Sleeve sale')
            ->where('payments.data.0.customerName', null)
            ->where('payments.data.0.submissionId', null)
            ->where('summary.total', '18.00')
            ->where('summary.count', 1)
            ->where('series.points.24.key', '2026-10-02')
            ->where('series.points.24.oneOffTotal', '18.00')
            ->where('series.points.24.oneOffCount', 1)
            ->where('series.points.24.submissionTotal', '0.00')
            ->where('series.points.24.total', '18.00'));
});

test('a one-off payment from another shop is not found', function () {
    $user = User::factory()->create();
    $payment = Payment::factory()->oneOff()->create();

    $this->actingAs($user)
        ->delete(route('payments.destroy', [$user->currentTeam, $payment]))
        ->assertNotFound();

    $this->assertModelExists($payment);
});

test('one-off payments are validated', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->post(route('payments.store', $user->currentTeam), [
            'amount' => '0',
            'paid_at' => 'nope',
            'method' => 'crypto',
        ])
        ->assertSessionHasErrors(['amount', 'paid_at', 'method']);
});

test('guests are redirected to the login page', function () {
    $team = Team::factory()->create();

    $this->get(route('payments.index', $team))
        ->assertRedirect(route('login'));

    $this->post(route('payments.store', $team), [
        'amount' => '10.00',
        'paid_at' => '2026-10-02',
        'method' => 'cash',
    ])->assertRedirect(route('login'));
});

test('a teammate sees only their shop payments for the last 30 days, with a total and daily chart', function () {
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
            ->has('payments.data', 3)
            ->where('payments.data.0.amount', '20.00')
            ->where('payments.data.0.customerName', 'Alice')
            ->where('payments.data.0.reference', 'VISA-1')
            ->where('payments.data.1.amount', '10.00')
            ->where('payments.data.2.amount', '99.00')
            ->where('summary.total', '129.00')
            ->where('summary.count', 3)
            ->where('payments.total', 3)
            ->where('summary.byMethod.0.method', 'cash')
            ->where('summary.byMethod.0.total', '109.00')
            ->where('summary.byMethod.1.method', 'card')
            ->where('summary.byMethod.1.total', '20.00')
            ->where('filters.period', 'last_30_days')
            ->where('filters.from', '2026-09-08')
            ->where('filters.to', '2026-10-07')
            ->where('series.granularity', 'day')
            ->has('series.points', 30)
            ->where('series.points.0.key', '2026-09-08')
            ->where('series.points.0.total', '0.00')
            ->where('series.points.7.key', '2026-09-15')
            ->where('series.points.7.total', '99.00')
            ->where('series.points.7.submissionTotal', '99.00')
            ->where('series.points.7.oneOffTotal', '0.00')
            ->where('series.points.23.key', '2026-10-01')
            ->where('series.points.23.total', '10.00')
            ->where('series.points.25.key', '2026-10-03')
            ->where('series.points.25.total', '20.00'));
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
            ->where('series.points.2.submissionTotal', '25.00')
            ->where('series.points.2.oneOffTotal', '0.00')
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

test('payment reports keep quote currencies separate when the shop currency changes', function () {
    $user = User::factory()->create();
    $team = $user->currentTeam;
    $team->settings()->update(['currency' => 'USD']);
    $quote = Estimate::factory()->for($team)->create(['currency' => 'CAD']);
    $quoted = Submission::factory()->for($team)->for($quote)->create();
    $manual = Submission::factory()->for($team)->create();
    Payment::factory()->for($quoted)->create(['amount' => 50, 'paid_at' => today()]);
    Payment::factory()->for($manual)->create(['amount' => 20, 'paid_at' => today()]);
    Payment::factory()->oneOff()->for($team)->create(['amount' => 5, 'paid_at' => today()]);

    $this->actingAs($user)->get(route('payments.index', $team))
        ->assertInertia(fn (Assert $page) => $page
            ->where('currency', 'USD')
            ->where('currencies', ['USD', 'CAD'])
            ->where('summary.total', '25.00')
            ->has('payments.data', 2));
    $this->get(route('payments.index', [$team, 'currency' => 'CAD']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('currency', 'CAD')
            ->where('summary.total', '50.00')
            ->has('payments.data', 1)
            ->where('payments.data.0.submissionId', $quoted->id));
    $this->get(route('dashboard', $team))
        ->assertInertia(fn (Assert $page) => $page
            ->where('currency', 'USD')
            ->where('stats.revenueThisMonth', '25.00'));
});
