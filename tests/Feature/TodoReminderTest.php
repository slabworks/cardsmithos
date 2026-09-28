<?php

use App\Models\Todo;
use App\Models\User;
use App\Notifications\Todos\TodoReminder;

test('the reminder email names the task, the due date, and the to-do list', function () {
    $user = User::factory()->create(['name' => 'Alex Chen']);
    $todo = Todo::factory()->for($user->currentTeam)->create([
        'body' => 'Call <Sam> & send the label',
        'due_on' => '2026-09-30',
        'remind_on' => '2026-09-28',
    ]);

    $message = (new TodoReminder($todo))->toMail($user);
    $html = (string) $message->render();

    expect($message->subject)->toBe('Reminder: Call <Sam> & send the label');
    expect($html)->toContain('Hi Alex Chen,')
        ->toContain('Call &lt;Sam&gt; &amp; send the label')
        ->toContain('Due Sep 30, 2026.')
        ->toContain(route('todos.index', $user->currentTeam))
        ->not->toContain('<Sam>');
});

test('a finished to-do has no reminder channels', function () {
    $user = User::factory()->create();
    $todo = Todo::factory()->for($user->currentTeam)->completed()->create([
        'remind_on' => '2026-09-28',
    ]);

    expect((new TodoReminder($todo))->via($user))->toBe([]);
});

test('an open reminder uses mail', function () {
    $user = User::factory()->create();
    $todo = Todo::factory()->for($user->currentTeam)->create([
        'remind_on' => '2026-09-28',
    ]);

    expect((new TodoReminder($todo))->via($user))->toBe(['mail']);
});
