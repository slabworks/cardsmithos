<?php

use App\Enums\TeamRole;
use App\Models\Team;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

function attachMember(Team $team, User $user, TeamRole $role): void
{
    $team->members()->attach($user, ['role' => $role->value]);
    $user->switchTeam($team);
}

test('a newly created team starts a card-free trial', function () {
    $user = User::factory()->create();

    $team = $user->currentTeam;

    expect($team->onGenericTrial())->toBeTrue()
        ->and($team->hasActiveAccess())->toBeTrue()
        ->and($team->trial_ends_at->isSameDay(now()->addDays(config('cardsmithos.billing.trial_days'))))->toBeTrue();
});

test('a team on trial can reach the dashboard', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('dashboard', $user->currentTeam))
        ->assertOk();
});

test('a team whose trial lapsed is redirected to billing', function () {
    $owner = User::factory()->create();
    $team = Team::factory()->trialExpired()->create();
    attachMember($team, $owner, TeamRole::Owner);

    $this->actingAs($owner)
        ->get(route('dashboard', $team))
        ->assertRedirect(route('billing.show', $team));
});

test('a team with a canceled subscription is locked out', function () {
    $owner = User::factory()->create();
    $team = Team::factory()->subscriptionCanceled()->create();
    attachMember($team, $owner, TeamRole::Owner);

    $this->actingAs($owner)
        ->get(route('dashboard', $team))
        ->assertRedirect(route('billing.show', $team));
});

test('a subscribed team can reach the dashboard', function () {
    $owner = User::factory()->create();
    $team = Team::factory()->subscribed()->create();
    attachMember($team, $owner, TeamRole::Owner);

    $this->actingAs($owner)
        ->get(route('dashboard', $team))
        ->assertOk();
});

test('billing page is reachable without an active subscription', function () {
    $owner = User::factory()->create();
    $team = Team::factory()->trialExpired()->create();
    attachMember($team, $owner, TeamRole::Owner);

    $this->actingAs($owner)
        ->get(route('billing.show', $team))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('billing/show')
            ->where('billing.hasAccess', false)
            ->where('billing.onTrial', false)
            ->where('billing.subscribed', false)
            ->where('canManageBilling', true));
});

test('non-owners see the billing page but cannot manage billing', function () {
    $owner = User::factory()->create();
    $member = User::factory()->create();
    $team = Team::factory()->create();
    attachMember($team, $owner, TeamRole::Owner);
    attachMember($team, $member, TeamRole::Admin);

    $this->actingAs($member)
        ->get(route('billing.show', $team))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('canManageBilling', false));
});

test('non-owners cannot start checkout', function (TeamRole $role) {
    $owner = User::factory()->create();
    $member = User::factory()->create();
    $team = Team::factory()->create();
    attachMember($team, $owner, TeamRole::Owner);
    attachMember($team, $member, $role);

    $this->actingAs($member)
        ->post(route('billing.checkout', $team))
        ->assertForbidden();
})->with([
    'admin' => TeamRole::Admin,
    'member' => TeamRole::Member,
]);

test('non-owners cannot open the billing portal', function () {
    $owner = User::factory()->create();
    $member = User::factory()->create();
    $team = Team::factory()->subscribed()->create();
    attachMember($team, $owner, TeamRole::Owner);
    attachMember($team, $member, TeamRole::Member);

    $this->actingAs($member)
        ->post(route('billing.portal', $team))
        ->assertForbidden();
});

test('users outside the team cannot see its billing page', function () {
    $owner = User::factory()->create();
    $stranger = User::factory()->create();
    $team = Team::factory()->create();
    attachMember($team, $owner, TeamRole::Owner);

    $this->actingAs($stranger)
        ->get(route('billing.show', $team))
        ->assertForbidden();
});

test('billing state is shared with every inertia page', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('dashboard', $user->currentTeam))
        ->assertInertia(fn (Assert $page) => $page
            ->where('billing.onTrial', true)
            ->where('billing.hasAccess', true)
            ->where('billing.subscribed', false));
});
