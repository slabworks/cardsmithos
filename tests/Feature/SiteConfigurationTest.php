<?php

use App\Models\BusinessSettings;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('optional features follow their own flag without disabling the repair workspace', function (bool $inquiries, bool $todos) {
    config([
        'cardsmithos.inquiries.enabled' => $inquiries,
        'cardsmithos.todos.enabled' => $todos,
    ]);

    $owner = User::factory()->create();
    $team = $owner->currentTeam;
    $shop = BusinessSettings::factory()->for($team)->listed()->create();

    $this->get(route('inquiry.create', $shop->store_slug))
        ->assertStatus($inquiries ? 200 : 404);

    $this->actingAs($owner)->get(route('dashboard', $team))
        ->assertInertia(fn (Assert $page) => $page
            ->component('dashboard')
            ->where('inquiriesEnabled', $inquiries)
            ->where('todosEnabled', $todos));

    $this->get(route('inquiries.index', $team))->assertStatus($inquiries ? 200 : 404);
    $this->get(route('todos.index', $team))->assertStatus($todos ? 200 : 404);
    $this->get(route('submissions.index', $team))->assertOk();
    $this->get(route('estimates.index', $team))->assertOk();
    $this->get(route('waivers.index', $team))->assertOk();
})->with([
    'both disabled' => [false, false],
    'inquiries only' => [true, false],
    'to-dos only' => [false, true],
    'both enabled' => [true, true],
]);
