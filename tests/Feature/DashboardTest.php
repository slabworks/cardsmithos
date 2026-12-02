<?php

use App\Enums\CardStatus;
use App\Enums\TeamRole;
use App\Models\BusinessSettings;
use App\Models\Card;
use App\Models\Estimate;
use App\Models\Expense;
use App\Models\Payment;
use App\Models\Shipment;
use App\Models\Submission;
use App\Models\Team;
use App\Models\TeamInvitation;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('guests are redirected to the login page', function () {
    $user = User::factory()->create();
    $team = $user->currentTeam;

    $response = $this->get(route('dashboard'));
    $response->assertRedirect(route('login'));
});

test('authenticated users can visit the dashboard', function () {
    $user = User::factory()->create();
    $team = $user->currentTeam;
    Submission::factory()->for($team)->create();

    $response = $this
        ->actingAs($user)
        ->get(route('dashboard'));

    $response->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('stats.openSubmissions', 1)
            ->missing('recentSubmissions'));
});

test('dashboard includes pending invitations for the authenticated user', function () {
    $owner = User::factory()->create(['name' => 'Taylor Otwell']);
    $invitedUser = User::factory()->create(['email' => 'invited@example.com']);
    $team = Team::factory()->create(['name' => 'Laravel Team']);

    $team->members()->attach($owner, ['role' => TeamRole::Owner->value]);

    $invitation = TeamInvitation::factory()->create([
        'team_id' => $team->id,
        'email' => 'invited@example.com',
        'invited_by' => $owner->id,
    ]);

    $response = $this
        ->actingAs($invitedUser)
        ->get(route('dashboard'));

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('dashboard')
        ->has('pendingInvitations', 1)
        ->where('pendingInvitations.0.code', $invitation->code)
        ->where('pendingInvitations.0.inviterName', 'Taylor Otwell')
        ->where('pendingInvitations.0.team.name', 'Laravel Team')
        ->where('pendingInvitations.0.team.slug', $team->slug)
        ->missing('pendingInvitations.0.teamName'),
    );
});

test('dashboard does not include accepted invitations', function () {
    $owner = User::factory()->create();
    $invitedUser = User::factory()->create(['email' => 'invited@example.com']);
    $team = Team::factory()->create();

    $team->members()->attach($owner, ['role' => TeamRole::Owner->value]);

    TeamInvitation::factory()->accepted()->create([
        'team_id' => $team->id,
        'email' => 'invited@example.com',
        'invited_by' => $owner->id,
    ]);

    $response = $this
        ->actingAs($invitedUser)
        ->get(route('dashboard'));

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('dashboard')
        ->has('pendingInvitations', 0),
    );
});

test('dashboard excludes expired invitations without deleting them', function () {
    $owner = User::factory()->create();
    $invitedUser = User::factory()->create(['email' => 'invited@example.com']);
    $team = Team::factory()->create();

    $team->members()->attach($owner, ['role' => TeamRole::Owner->value]);

    $invitation = TeamInvitation::factory()->expired()->create([
        'team_id' => $team->id,
        'email' => 'invited@example.com',
        'invited_by' => $owner->id,
    ]);

    $response = $this
        ->actingAs($invitedUser)
        ->get(route('dashboard'));

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('dashboard')
        ->has('pendingInvitations', 0),
    );

    $this->assertDatabaseHas('team_invitations', [
        'id' => $invitation->id,
    ]);
});

test('dashboard does not include or delete other users invitations', function () {
    $owner = User::factory()->create();
    $invitedUser = User::factory()->create(['email' => 'invited@example.com']);
    $team = Team::factory()->create();

    $team->members()->attach($owner, ['role' => TeamRole::Owner->value]);

    $invitation = TeamInvitation::factory()->expired()->create([
        'team_id' => $team->id,
        'email' => 'someone@example.com',
        'invited_by' => $owner->id,
    ]);

    $response = $this
        ->actingAs($invitedUser)
        ->get(route('dashboard'));

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('dashboard')
        ->has('pendingInvitations', 0),
    );

    $this->assertDatabaseHas('team_invitations', [
        'id' => $invitation->id,
    ]);
});

test('revenue this month excludes shipping charged on the submission', function () {
    $this->travelTo('2026-10-07');

    $user = User::factory()->create();
    $submission = Submission::factory()->for($user->currentTeam)->create();

    Card::factory()->for($submission)->manualFee(100)->create();
    Shipment::factory()->for($submission)->create([
        'amount' => '12.00',
        'shipped_at' => '2026-09-15',
    ]);
    Shipment::factory()->for($submission)->inbound()->create([
        'amount' => '8.00',
        'shipped_at' => '2026-09-20',
    ]);
    Payment::factory()->for($submission)->create([
        'amount' => '120.00',
        'paid_at' => '2026-10-07',
    ]);

    $this->actingAs($user)
        ->get(route('dashboard', $user->currentTeam))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('stats.revenueThisMonth', '100.00'));
});

test('revenue this month includes payments that have no shipping', function () {
    $this->travelTo('2026-10-07');

    $user = User::factory()->create();
    $team = $user->currentTeam;
    $submission = Submission::factory()->for($team)->create();

    Payment::factory()->for($submission)->create([
        'amount' => '40.00',
        'paid_at' => '2026-10-02',
    ]);
    Payment::factory()->oneOff()->for($team)->create([
        'amount' => '15.00',
        'paid_at' => '2026-10-03',
    ]);

    $this->actingAs($user)
        ->get(route('dashboard', $team))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('stats.revenueThisMonth', '55.00'));
});

test('dashboard projects month end net revenue from the current daily pace', function () {
    $this->travelTo('2026-10-10 12:00:00');

    $user = User::factory()->create();
    $team = $user->currentTeam;
    Payment::factory()->oneOff()->for($team)->create([
        'amount' => '40.00',
        'paid_at' => '2026-10-05',
    ]);
    Payment::factory()->oneOff()->for($team)->create([
        'amount' => '60.00',
        'paid_at' => '2026-10-10',
    ]);

    $this->actingAs($user)
        ->get(route('dashboard', $team))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('revenueProjection.today', 10)
            ->where('revenueProjection.daysInMonth', 31)
            ->where('revenueProjection.projectedTotal', '310.00')
            ->where('revenueProjection.points.1.total', '40.00')
            ->where('revenueProjection.points.2.total', '100.00'));
});

test('the revenue chart allocates shipping on cumulative collections and includes month end in the latest point', function () {
    $this->travelTo('2026-10-30');
    $user = User::factory()->create();
    $team = $user->currentTeam;
    $submission = Submission::factory()->for($team)->create();
    Card::factory()->for($submission)->manualFee(100)->create();
    Shipment::factory()->for($submission)->create(['amount' => '20.00']);
    Payment::factory()->for($submission)->create(['amount' => '20.00', 'paid_at' => '2026-10-01']);
    Payment::factory()->for($submission)->create(['amount' => '20.00', 'paid_at' => '2026-10-10']);
    Payment::factory()->for($submission)->create(['amount' => '80.00', 'paid_at' => '2026-10-31']);
    Payment::factory()->oneOff()->for($team)->create(['amount' => '4.25', 'paid_at' => '2026-10-06']);

    $this->actingAs($user)->get(route('dashboard', $team))
        ->assertInertia(fn (Assert $page) => $page
            ->where('revenueProjection.points', [
                ['day' => 1, 'total' => '16.67'],
                ['day' => 5, 'total' => '16.67'],
                ['day' => 10, 'total' => '37.58'],
                ['day' => 15, 'total' => '37.58'],
                ['day' => 20, 'total' => '37.58'],
                ['day' => 25, 'total' => '37.58'],
                ['day' => 30, 'total' => '104.25'],
            ])
            ->where('submissionProfit.submissions.0.revenue', '100.00'));
});

test('revenue this month ignores payments outside the month and other teams', function () {
    $this->travelTo('2026-10-07');

    $user = User::factory()->create();
    $team = $user->currentTeam;
    $submission = Submission::factory()->for($team)->create();

    Payment::factory()->for($submission)->create([
        'amount' => '40.00',
        'paid_at' => '2026-10-02',
    ]);
    Payment::factory()->for($submission)->create([
        'amount' => '80.00',
        'paid_at' => '2026-09-30',
    ]);

    $other = User::factory()->create();
    $otherSubmission = Submission::factory()->for($other->currentTeam)->create();
    Payment::factory()->for($otherSubmission)->create([
        'amount' => '500.00',
        'paid_at' => '2026-10-02',
    ]);

    $this->actingAs($user)
        ->get(route('dashboard', $team))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('stats.revenueThisMonth', '40.00'));
});

test('revenue this month removes only the shipping share of a partial payment', function () {
    $this->travelTo('2026-10-07');

    $user = User::factory()->create();
    $submission = Submission::factory()->for($user->currentTeam)->create();

    Card::factory()->for($submission)->manualFee(100)->create();
    Shipment::factory()->for($submission)->create(['amount' => '20.00']);
    Payment::factory()->for($submission)->create([
        'amount' => '60.00',
        'paid_at' => '2026-10-07',
    ]);

    $this->actingAs($user)
        ->get(route('dashboard', $user->currentTeam))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('stats.revenueThisMonth', '50.00'));
});

test('dashboard counts and billing use only customers and estimates belonging to the selected shop', function () {
    $user = User::factory()->create();
    $team = $user->currentTeam;
    $other = Team::factory()->create();
    $other->members()->attach($user, ['role' => TeamRole::Member->value]);
    $otherSubmission = Submission::factory()->for($other)->withWaiver()->create();
    $foreignQuote = Estimate::factory()->for($other)->create(['currency' => 'USD', 'tax_basis_points' => 10000]);

    $submission = Submission::factory()->for($team)->withWaiver()->create(['estimate_id' => $foreignQuote->id]);
    Card::factory()->for($submission)->manualFee(100)->create(['status' => CardStatus::InProgress]);
    Shipment::factory()->for($submission)->create(['amount' => '50.00']);
    Payment::factory()->for($submission)->create(['amount' => '75.00', 'paid_at' => today()]);

    $mismatched = Submission::factory()->for($team)->for($otherSubmission->customer)->create();
    Card::factory()->for($mismatched)->create(['status' => CardStatus::InProgress]);
    Payment::factory()->for($mismatched)->create(['amount' => '400.00', 'paid_at' => today()]);

    $this->actingAs($user)->get(route('dashboard', $team))
        ->assertInertia(fn (Assert $page) => $page
            ->where('stats.customers', 1)
            ->where('stats.openSubmissions', 1)
            ->where('stats.cardsInProgress', 1)
            ->where('stats.unsignedWaivers', 1)
            ->where('stats.revenueThisMonth', '50.00')
            ->has('submissionProfit.submissions', 1)
            ->where('submissionProfit.submissions.0.customerName', $submission->customer->name));
});

test('revenue this month splits a shipping deduction across months a submission was paid', function () {
    $this->travelTo('2026-10-07');

    $user = User::factory()->create();
    $submission = Submission::factory()->for($user->currentTeam)->create();

    Card::factory()->for($submission)->manualFee(100)->create();
    Shipment::factory()->for($submission)->create(['amount' => '20.00']);
    Payment::factory()->for($submission)->create([
        'amount' => '60.00',
        'paid_at' => '2026-09-15',
    ]);
    Payment::factory()->for($submission)->create([
        'amount' => '60.00',
        'paid_at' => '2026-10-07',
    ]);

    $this->actingAs($user)
        ->get(route('dashboard', $user->currentTeam))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('stats.revenueThisMonth', '50.00'));
});

test('revenue this month does not remove more shipping than was charged', function () {
    $this->travelTo('2026-10-07');

    $user = User::factory()->create();
    $submission = Submission::factory()->for($user->currentTeam)->create();

    Card::factory()->for($submission)->manualFee(100)->create();
    Shipment::factory()->for($submission)->create(['amount' => '20.00']);
    Payment::factory()->for($submission)->create([
        'amount' => '200.00',
        'paid_at' => '2026-10-07',
    ]);

    $this->actingAs($user)
        ->get(route('dashboard', $user->currentTeam))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('stats.revenueThisMonth', '180.00'));
});

test('revenue this month keeps tax and drops the shipping share of the payment', function (bool $quoted) {
    $this->travelTo('2026-10-07');

    $user = User::factory()->create();
    $team = $user->currentTeam;
    $submission = Submission::factory()->for($team)->create();
    if ($quoted) {
        $submission->estimate()->associate(Estimate::factory()->for($team)->create(['currency' => 'USD', 'tax_basis_points' => 1300]));
        $submission->save();
    }

    BusinessSettings::factory()->for($team)->withTax($quoted ? 0 : 13)->create();
    Card::factory()->for($submission)->manualFee(100)->create();
    Shipment::factory()->for($submission)->create(['amount' => '20.00']);
    Payment::factory()->for($submission)->create([
        'amount' => '66.50',
        'paid_at' => '2026-10-07',
    ]);

    $this->actingAs($user)
        ->get(route('dashboard', $team))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('stats.revenueThisMonth', '56.50'));
})->with(['shop rate' => false, 'approved quote rate' => true]);

test('submission profit allocates monthly non shipping expenses across paid submissions', function () {
    $this->travelTo('2026-10-07');
    $user = User::factory()->create();
    $team = $user->currentTeam;
    $first = Submission::factory()->for($team)->create();
    $second = Submission::factory()->for($team)->create();
    Submission::factory()->for($team)->create();
    Card::factory()->for($first)->manualFee(100)->create();
    Shipment::factory()->for($first)->create(['amount' => '20.00']);
    Payment::factory()->for($first)->create(['amount' => '60.00', 'paid_at' => '2026-09-20']);
    Payment::factory()->for($first)->create(['amount' => '60.00', 'paid_at' => '2026-10-07']);
    Payment::factory()->for($second)->create(['amount' => '100.00', 'paid_at' => '2026-10-07']);
    Payment::factory()->oneOff()->for($team)->create(['amount' => '500.00', 'paid_at' => '2026-10-07']);
    Expense::factory()->for($team)->create([
        'amount' => '30.01', 'category' => 'supplies', 'occurred_at' => '2026-10-01',
    ]);
    Expense::factory()->for($team)->create([
        'amount' => '20.00', 'category' => 'shipping', 'occurred_at' => '2026-10-01',
    ]);
    Expense::factory()->for($team)->create([
        'amount' => '200.00', 'category' => 'supplies', 'occurred_at' => '2026-09-30',
    ]);
    $otherSubmission = Submission::factory()->create();
    Payment::factory()->for($otherSubmission)->create(['amount' => '500.00', 'paid_at' => '2026-10-07']);
    Expense::factory()->create(['amount' => '999.00', 'category' => 'supplies', 'occurred_at' => '2026-10-01']);

    $this->actingAs($user)->get(route('dashboard', $team))
        ->assertInertia(fn (Assert $page) => $page
            ->where('submissionProfit.count', 2)
            ->where('submissionProfit.average', '60.00')
            ->where('submissionProfit.total', '119.99')
            ->where('submissionProfit.expenses', '30.01')
            ->has('submissionProfit.submissions', 2)
            ->where('submissionProfit.submissions.0.id', $second->id)
            ->where('submissionProfit.submissions.0.revenue', '100.00')
            ->where('submissionProfit.submissions.0.expenses', '15.01')
            ->where('submissionProfit.submissions.0.profit', '84.99')
            ->where('submissionProfit.submissions.1.revenue', '50.00')
            ->where('submissionProfit.submissions.1.expenses', '15.00')
            ->where('submissionProfit.submissions.1.profit', '35.00'));
});

test('submission profit is unavailable without submission payments this month', function () {
    $this->travelTo('2026-10-07');
    $user = User::factory()->create();
    Payment::factory()->oneOff()->for($user->currentTeam)->create(['amount' => '500.00', 'paid_at' => '2026-10-07']);
    $submission = Submission::factory()->for($user->currentTeam)->create();
    Payment::factory()->for($submission)->create(['amount' => '100.00', 'paid_at' => '2026-09-30']);

    $this->actingAs($user)->get(route('dashboard', $user->currentTeam))
        ->assertInertia(fn (Assert $page) => $page
            ->where('submissionProfit.average', null)
            ->where('submissionProfit.count', 0)
            ->where('submissionProfit.total', '0.00')
            ->has('submissionProfit.submissions', 0));
});

test('submission profit includes losses and tax in line with dashboard revenue', function () {
    $this->travelTo('2026-10-07');
    $user = User::factory()->create();
    $team = $user->currentTeam;
    BusinessSettings::factory()->for($team)->withTax(13)->create();
    $submission = Submission::factory()->for($team)->create();
    Card::factory()->for($submission)->manualFee(100)->create();
    Shipment::factory()->for($submission)->create(['amount' => '20.00']);
    Payment::factory()->for($submission)->create(['amount' => '66.50', 'paid_at' => '2026-10-07']);
    Expense::factory()->for($team)->create([
        'amount' => '100.00', 'category' => 'supplies', 'occurred_at' => '2026-10-07',
    ]);

    $this->actingAs($user)->get(route('dashboard', $team))
        ->assertInertia(fn (Assert $page) => $page
            ->where('submissionProfit.average', '-43.50')
            ->where('submissionProfit.total', '-43.50')
            ->where('submissionProfit.submissions.0.profit', '-43.50'));
});

test('submission profit average includes submissions beyond the eight displayed', function () {
    $this->travelTo('2026-10-07');
    $user = User::factory()->create();
    $team = $user->currentTeam;
    $older = Submission::factory()->for($team)->create();
    Payment::factory()->for($older)->create(['amount' => '90.00', 'paid_at' => '2026-10-07']);
    Submission::factory()->for($team)->count(8)->create()->each(function (Submission $submission): void {
        Payment::factory()->for($submission)->create(['amount' => '45.00', 'paid_at' => '2026-10-07']);
    });

    $this->actingAs($user)->get(route('dashboard', $team))
        ->assertInertia(fn (Assert $page) => $page
            ->where('submissionProfit.count', 9)
            ->where('submissionProfit.total', '450.00')
            ->where('submissionProfit.average', '50.00')
            ->has('submissionProfit.submissions', 8));
});
