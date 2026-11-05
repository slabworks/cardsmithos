<?php

use App\Enums\TeamRole;
use App\Models\BusinessSettings;
use App\Models\Card;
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

    $response = $this
        ->actingAs($user)
        ->get(route('dashboard'));

    $response->assertOk();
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

test('revenue this month keeps tax and drops the shipping share of the payment', function () {
    $this->travelTo('2026-10-07');

    $user = User::factory()->create();
    $team = $user->currentTeam;
    $submission = Submission::factory()->for($team)->create();

    BusinessSettings::factory()->for($team)->withTax(13)->create();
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
});
