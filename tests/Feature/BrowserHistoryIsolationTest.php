<?php

use App\Enums\TeamRole;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Submission;
use App\Models\Team;
use App\Models\User;
use Illuminate\Http\Request;

beforeEach(function () {
    $this->withHeaders([
        'X-Inertia' => 'true',
        'X-Inertia-Version' => app(HandleInertiaRequests::class)->version(Request::create('/')) ?? '',
    ]);
});

test('ending the session clears encrypted shop history on the guest landing page', function (string $action) {
    $owner = User::factory()->create();
    $this->actingAs($owner)->get(route('customers.index', $owner->currentTeam))->assertOk()
        ->assertJsonPath('encryptHistory', true)->assertJsonMissingPath('clearHistory');

    $response = $action === 'logout'
        ? $this->post(route('logout'))
        : $this->delete(route('profile.destroy'), ['password' => 'password']);
    $response->assertRedirect(route('home'));

    $this->get($response->headers->get('Location'))->assertOk()
        ->assertJsonPath('props.auth.user', null)
        ->assertJsonPath('clearHistory', true)->assertJsonPath('encryptHistory', true);
    $this->get(route('home'))->assertOk()->assertJsonMissingPath('clearHistory');
})->with(['logout', 'account deletion']);

test('starting a new authenticated session clears previous history on the shop dashboard', function () {
    $owner = User::factory()->create();

    $response = $this->post(route('login.store'), ['email' => $owner->email, 'password' => 'password']);
    $response->assertRedirect(route('dashboard', $owner->currentTeam));

    $this->get($response->headers->get('Location'))->assertOk()
        ->assertJsonPath('clearHistory', true)->assertJsonPath('encryptHistory', true)
        ->assertJsonPath('props.currentTeam.id', $owner->current_team_id);
});

test('a guest reaching the login page after losing their session clears old browser history', function () {
    $team = Team::factory()->create();
    $response = $this->get(route('customers.index', $team))->assertRedirect(route('login'));

    $this->get($response->headers->get('Location'))->assertOk()
        ->assertJsonPath('component', 'auth/login')->assertJsonPath('clearHistory', true);
});

test('moving between shop workspaces rotates history once', function (string $switch) {
    $user = User::factory()->create();
    $first = $user->currentTeam;
    $second = Team::factory()->create();
    $second->members()->attach($user, ['role' => TeamRole::Member]);
    $this->actingAs($user)->get(route('customers.index', $first))->assertJsonMissingPath('clearHistory');

    $destination = route('dashboard', $second);
    if ($switch === 'team switcher') {
        $response = $this->from(route('customers.index', $first))->post(route('teams.switch', $second));
        $response->assertRedirect($destination);
        $destination = $response->headers->get('Location');
    }
    $this->get($destination)->assertOk()->assertJsonPath('clearHistory', true)
        ->assertJsonPath('props.currentTeam.id', $second->id);
    $this->get(route('customers.index', $second))->assertOk()->assertJsonPath('encryptHistory', true)->assertJsonMissingPath('clearHistory');
})->with(['team switcher', 'workspace URL']);

test('a public customer portal requests encrypted browser history', function () {
    $submission = Submission::factory()->create();

    $this->get($submission->portalUrl())->assertOk()->assertJsonPath('encryptHistory', true);
});
