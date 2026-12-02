<?php

use App\Enums\TeamRole;
use App\Models\Todo;
use App\Models\User;
use App\Notifications\Todos\TodoReminder;
use Illuminate\Notifications\Events\NotificationSkipped;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;

test('a queued to-do reminder is skipped when to-dos are hidden before mail delivery', function () {
    config(['cardsmithos.todos.enabled' => false]);
    Event::fake([NotificationSkipped::class]);
    $author = User::factory()->create();
    $todo = Todo::factory()->for($author->currentTeam)->create([
        'user_id' => $author->id,
        'remind_on' => '2026-09-28',
    ]);

    Notification::sendNow($author, new TodoReminder($todo), ['mail']);

    Event::assertDispatched(NotificationSkipped::class);
});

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

test('a queued to-do reminder is skipped when the recipient leaves the shop before delivery', function () {
    config(['cardsmithos.todos.enabled' => true]);
    Event::fake([NotificationSkipped::class]);
    $owner = User::factory()->create();
    $author = User::factory()->create();
    $team = $owner->currentTeam;
    $team->members()->attach($author, ['role' => TeamRole::Member->value]);
    $todo = Todo::factory()->for($team)->for($author, 'creator')->create(['remind_on' => today()]);
    $notification = new TodoReminder($todo);
    $team->members()->detach($author);

    Notification::sendNow($author, $notification, ['mail']);

    Event::assertDispatched(NotificationSkipped::class);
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
