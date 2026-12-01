<?php

use App\Models\Todo;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('shop to-dos are hidden by default and existing items return when enabled', function () {
    $owner = User::factory()->create();
    $team = $owner->currentTeam;
    $todo = Todo::factory()->for($team)->create(['body' => 'Send return instructions']);

    $this->actingAs($owner)->get(route('dashboard', $team))
        ->assertInertia(fn (Assert $page) => $page->where('todosEnabled', false));
    $this->get(route('todos.index', $team))->assertNotFound();
    $this->post(route('todos.store', $team), ['body' => 'Order card sleeves'])->assertNotFound();
    $this->patch(route('todos.update', [$team, $todo]), ['body' => 'Changed instructions'])->assertNotFound();
    $this->delete(route('todos.destroy', [$team, $todo]))->assertNotFound();

    config(['cardsmithos.todos.enabled' => true]);

    $this->get(route('todos.index', $team))->assertInertia(fn (Assert $page) => $page
        ->where('todosEnabled', true)
        ->has('todos', 1)
        ->where('todos.0.id', $todo->id)
        ->where('todos.0.body', 'Send return instructions'));
});
