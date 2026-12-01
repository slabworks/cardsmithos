<?php

use App\Enums\TeamRole;
use App\Models\Team;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('shop access continues for every team role a year after signup', function (TeamRole $role) {
    $user = User::factory()->create();
    $team = Team::factory()->create();
    $team->members()->attach($user, ['role' => $role->value]);
    $user->switchTeam($team);

    $this->travel(1)->years();

    $this->actingAs($user)->get(route('dashboard', $team))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('dashboard')->missing('billing'));
})->with(TeamRole::cases());

test('the former platform billing endpoints are unavailable', function () {
    $user = User::factory()->create();
    $shop = $user->currentTeam->slug;

    $this->actingAs($user);
    $this->get("/$shop/billing")->assertNotFound();
    $this->post("/$shop/billing/checkout")->assertNotFound();
    $this->post("/$shop/billing/portal")->assertNotFound();
    $this->post('/stripe/webhook')->assertNotFound();
});
