<?php

use App\Models\Todo;
use App\Models\User;
use App\Notifications\Todos\TodoReminder;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    config(['cardsmithos.todos.enabled' => true]);
});

test('the reminder schedule runs only when to-dos are enabled', function (bool $enabled) {
    config(['cardsmithos.todos.enabled' => $enabled]);
    $reminders = collect(app(Schedule::class)->events())
        ->sole(fn ($event) => str_contains($event->command ?? '', 'todos:send-reminders'));

    expect($reminders->filtersPass(app()))->toBe($enabled);
})->with([false, true]);

test('due reminders stay pending until to-dos are enabled again', function () {
    Notification::fake();
    $this->travelTo('2026-09-28 15:00:00');
    $author = User::factory()->create();
    $todo = Todo::factory()->for($author->currentTeam)->create([
        'user_id' => $author->id,
        'remind_on' => '2026-09-28',
    ]);

    config(['cardsmithos.todos.enabled' => false]);
    $this->artisan('todos:send-reminders')->assertSuccessful();

    Notification::assertNothingSent();
    expect($todo->fresh()->reminder_sent_at)->toBeNull();

    config(['cardsmithos.todos.enabled' => true]);
    $this->artisan('todos:send-reminders')->assertSuccessful();
    Notification::assertSentTo($author, TodoReminder::class);
});

test('the reminder emails whoever added the to-do when that day has arrived', function () {
    $this->travelTo('2026-09-28 15:00:00');
    $author = User::factory()->create();
    $other = User::factory()->create();
    $todo = Todo::factory()->for($author->currentTeam)->create([
        'user_id' => $author->id,
        'body' => 'Email Jordan',
        'due_on' => '2026-09-30',
        'remind_on' => '2026-09-28',
    ]);
    $later = Todo::factory()->for($author->currentTeam)->create([
        'user_id' => $author->id,
        'remind_on' => '2026-09-29',
    ]);

    Notification::fake();

    $this->artisan('todos:send-reminders')->assertSuccessful();

    Notification::assertSentTo($author, TodoReminder::class, function (TodoReminder $notification) use ($todo): bool {
        return $notification->todo->is($todo);
    });
    Notification::assertNotSentTo($other, TodoReminder::class);
    expect($todo->fresh()->reminder_sent_at?->toDateTimeString())->toBe('2026-09-28 15:00:00')
        ->and($later->fresh()->reminder_sent_at)->toBeNull();
});

test('the reminder emails the shop owner when the to-do has no author', function () {
    $this->travelTo('2026-09-28 15:00:00');
    $owner = User::factory()->create();
    $todo = Todo::factory()->for($owner->currentTeam)->create([
        'user_id' => null,
        'remind_on' => '2026-09-27',
    ]);

    Notification::fake();

    $this->artisan('todos:send-reminders')->assertSuccessful();

    Notification::assertSentTo($owner, TodoReminder::class, function (TodoReminder $notification) use ($todo): bool {
        return $notification->todo->is($todo);
    });
});

test('a finished to-do does not send a reminder', function () {
    $this->travelTo('2026-09-28 15:00:00');
    $user = User::factory()->create();
    Todo::factory()->for($user->currentTeam)->completed()->create([
        'user_id' => $user->id,
        'remind_on' => '2026-09-28',
    ]);

    Notification::fake();

    $this->artisan('todos:send-reminders')->assertSuccessful();

    Notification::assertNothingSent();
});

test('a reminder is emailed only once', function () {
    $this->travelTo('2026-09-28 15:00:00');
    $user = User::factory()->create();
    Todo::factory()->for($user->currentTeam)->create([
        'user_id' => $user->id,
        'remind_on' => '2026-09-28',
    ]);

    Notification::fake();

    $this->artisan('todos:send-reminders')->assertSuccessful();
    $this->artisan('todos:send-reminders')->assertSuccessful();

    Notification::assertSentToTimes($user, TodoReminder::class, 1);
});
