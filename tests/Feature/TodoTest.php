<?php

use App\Models\Team;
use App\Models\Todo;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    config(['cardsmithos.todos.enabled' => true]);
});

test('guests are redirected to the login page', function () {
    $user = User::factory()->create();

    $this->get(route('todos.index', $user->currentTeam))
        ->assertRedirect(route('login'));
});

test('someone outside the shop cannot open its to-dos', function () {
    $owner = User::factory()->create();
    $outsider = User::factory()->create();

    $this->actingAs($outsider)
        ->get(route('todos.index', $owner->currentTeam))
        ->assertForbidden();
});

test('a teammate sees only their shop to-dos with open items first', function () {
    $user = User::factory()->create();
    $team = $user->currentTeam;
    Todo::factory()->for($team)->create([
        'body' => 'Email Jordan',
        'created_at' => '2026-09-01 10:00:00',
    ]);
    Todo::factory()->for($team)->create([
        'body' => 'Send return shipping instructions',
        'created_at' => '2026-09-02 10:00:00',
    ]);
    Todo::factory()->for($team)->completed()->create([
        'body' => 'Order sleeves',
        'completed_at' => '2026-09-03 10:00:00',
    ]);
    Todo::factory()->create(['body' => 'Foreign shop task']);

    $this->actingAs($user)
        ->get(route('todos.index', $team))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('todos/index')
            ->has('todos', 3)
            ->where('todos.0.body', 'Send return shipping instructions')
            ->where('todos.0.completed', false)
            ->where('todos.1.body', 'Email Jordan')
            ->where('todos.1.completed', false)
            ->where('todos.2.body', 'Order sleeves')
            ->where('todos.2.completed', true));
});

test('a teammate can add a to-do', function () {
    $user = User::factory()->create();
    $team = $user->currentTeam;
    $other = Team::factory()->create();

    $this->actingAs($user)
        ->post(route('todos.store', $team), [
            'body' => 'Email Jordan about the return',
            'team_id' => $other->id,
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('todos.index', $team));

    $todo = Todo::query()->sole();

    expect($todo->team_id)->toBe($team->id)
        ->and($todo->user_id)->toBe($user->id)
        ->and($todo->body)->toBe('Email Jordan about the return')
        ->and($todo->completed_at)->toBeNull()
        ->and($todo->due_on)->toBeNull()
        ->and($todo->remind_on)->toBeNull();
});

test('open to-dos are ordered overdue, then upcoming, then undated', function () {
    $this->travelTo('2026-09-28 12:00:00');
    $user = User::factory()->create();
    $team = $user->currentTeam;
    Todo::factory()->for($team)->create([
        'body' => 'Older undated',
        'created_at' => '2026-09-01 10:00:00',
    ]);
    Todo::factory()->for($team)->create([
        'body' => 'Newer undated',
        'created_at' => '2026-09-02 10:00:00',
    ]);
    Todo::factory()->for($team)->create([
        'body' => 'Overdue',
        'due_on' => '2026-09-01',
    ]);
    Todo::factory()->for($team)->create([
        'body' => 'Due today',
        'due_on' => '2026-09-28',
    ]);
    Todo::factory()->for($team)->create([
        'body' => 'Due later',
        'due_on' => '2026-10-02',
    ]);
    Todo::factory()->for($team)->completed()->create(['body' => 'Finished']);

    $this->actingAs($user)
        ->get(route('todos.index', $team))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('todos', 6)
            ->where('todos.0.body', 'Overdue')
            ->where('todos.0.overdue', true)
            ->where('todos.1.body', 'Due today')
            ->where('todos.1.dueToday', true)
            ->where('todos.1.overdue', false)
            ->where('todos.2.body', 'Due later')
            ->where('todos.3.body', 'Newer undated')
            ->where('todos.4.body', 'Older undated')
            ->where('todos.5.body', 'Finished')
            ->where('todos.5.completed', true));
});

test('a teammate can be emailed a number of days before the due date', function () {
    $user = User::factory()->create();
    $team = $user->currentTeam;

    $this->actingAs($user)
        ->post(route('todos.store', $team), [
            'body' => 'Send return shipping instructions',
            'due_on' => '2026-10-10',
            'reminder_mode' => 'days_before',
            'remind_days_before' => 3,
            'reminder_sent_at' => '2026-10-01 00:00:00',
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('todos.index', $team));

    $todo = Todo::query()->sole();

    expect($todo->due_on?->toDateString())->toBe('2026-10-10')
        ->and($todo->remind_days_before)->toBe(3)
        ->and($todo->remind_on?->toDateString())->toBe('2026-10-07')
        ->and($todo->reminder_sent_at)->toBeNull();
});

test('a teammate can set an email reminder on a chosen day', function () {
    $user = User::factory()->create();
    $team = $user->currentTeam;

    $this->actingAs($user)
        ->post(route('todos.store', $team), [
            'body' => 'Email Jordan',
            'due_on' => null,
            'reminder_mode' => 'on_date',
            'remind_on' => '2026-10-05',
        ])
        ->assertSessionHasNoErrors();

    $todo = Todo::query()->sole();

    expect($todo->due_on)->toBeNull()
        ->and($todo->remind_on?->toDateString())->toBe('2026-10-05')
        ->and($todo->remind_days_before)->toBeNull();
});

test('a to-do schedule is validated', function (array $payload, string $field, string $message) {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->post(route('todos.store', $user->currentTeam), [
            'body' => 'Email Jordan',
            ...$payload,
        ])
        ->assertSessionHasErrors([$field => $message]);
})->with([
    'days before without a due date' => [
        ['reminder_mode' => 'days_before', 'remind_days_before' => 2],
        'due_on',
        'Set a due date to remind you before it.',
    ],
    'email on a date without the date' => [
        ['reminder_mode' => 'on_date'],
        'remind_on',
        'Choose the day to send the email.',
    ],
    'too many days before' => [
        ['due_on' => '2026-10-10', 'reminder_mode' => 'days_before', 'remind_days_before' => 400],
        'remind_days_before',
        'Remind at most 365 days before the due date.',
    ],
    'invalid due date' => [
        ['due_on' => 'someday', 'reminder_mode' => 'none'],
        'due_on',
        'Enter a valid due date.',
    ],
]);

test('moving the due date moves a days-before reminder and lets it send again', function () {
    $user = User::factory()->create();
    $todo = Todo::factory()->for($user->currentTeam)->create([
        'due_on' => '2026-10-10',
        'remind_on' => '2026-10-08',
        'remind_days_before' => 2,
        'reminder_sent_at' => '2026-10-08 09:00:00',
    ]);

    $this->actingAs($user)
        ->patch(route('todos.update', [$user->currentTeam, $todo]), [
            'due_on' => '2026-10-12',
            'reminder_mode' => 'days_before',
            'remind_days_before' => 2,
        ])
        ->assertSessionHasNoErrors();

    $updated = $todo->fresh();

    expect($updated->due_on?->toDateString())->toBe('2026-10-12')
        ->and($updated->remind_on?->toDateString())->toBe('2026-10-10')
        ->and($updated->remind_days_before)->toBe(2)
        ->and($updated->reminder_sent_at)->toBeNull();
});

test('turning off the email reminder clears it', function () {
    $user = User::factory()->create();
    $todo = Todo::factory()->for($user->currentTeam)->create([
        'due_on' => '2026-10-10',
        'remind_on' => '2026-10-08',
        'remind_days_before' => 2,
        'reminder_sent_at' => '2026-10-08 09:00:00',
    ]);

    $this->actingAs($user)
        ->patch(route('todos.update', [$user->currentTeam, $todo]), [
            'due_on' => '2026-10-10',
            'reminder_mode' => 'none',
        ])
        ->assertSessionHasNoErrors();

    $updated = $todo->fresh();

    expect($updated->due_on?->toDateString())->toBe('2026-10-10')
        ->and($updated->remind_on)->toBeNull()
        ->and($updated->remind_days_before)->toBeNull()
        ->and($updated->reminder_sent_at)->toBeNull();
});

test('a to-do description is validated', function (array $payload, string $message) {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->post(route('todos.store', $user->currentTeam), $payload)
        ->assertSessionHasErrors(['body' => $message]);
})->with([
    'missing' => [[], 'Write what needs doing.'],
    'blank' => [['body' => '   '], 'Write what needs doing.'],
    'too long' => [['body' => str_repeat('a', 501)], 'Keep the to-do under 500 characters.'],
]);

test('a teammate can rename a to-do without changing when it was finished', function () {
    $user = User::factory()->create();
    $todo = Todo::factory()->for($user->currentTeam)->create([
        'body' => 'Email Jordan',
        'completed_at' => '2026-09-01 09:00:00',
        'due_on' => '2026-10-10',
        'remind_on' => '2026-10-08',
        'remind_days_before' => 2,
    ]);

    $this->actingAs($user)
        ->patch(route('todos.update', [$user->currentTeam, $todo]), [
            'body' => 'Email Jordan about the return',
            'team_id' => 999,
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('todos.index', $user->currentTeam));

    $updated = $todo->fresh();

    expect($updated->body)->toBe('Email Jordan about the return')
        ->and($updated->completed_at?->toDateTimeString())->toBe('2026-09-01 09:00:00')
        ->and($updated->due_on?->toDateString())->toBe('2026-10-10')
        ->and($updated->remind_on?->toDateString())->toBe('2026-10-08')
        ->and($updated->team_id)->toBe($user->currentTeam->id);
});

test('updating a to-do rejects a blank description', function () {
    $user = User::factory()->create();
    $todo = Todo::factory()->for($user->currentTeam)->create(['body' => 'Email Jordan']);

    $this->actingAs($user)
        ->patch(route('todos.update', [$user->currentTeam, $todo]), [
            'body' => '',
        ])
        ->assertSessionHasErrors(['body' => 'Write what needs doing.']);

    expect($todo->fresh()->body)->toBe('Email Jordan');
});

test('a teammate can mark a to-do done', function () {
    $this->travelTo('2026-09-28 16:00:00');
    $user = User::factory()->create();
    $todo = Todo::factory()->for($user->currentTeam)->create([
        'due_on' => '2026-10-01',
        'remind_on' => '2026-09-29',
        'remind_days_before' => 2,
    ]);

    $this->actingAs($user)
        ->patch(route('todos.update', [$user->currentTeam, $todo]), [
            'completed' => true,
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('todos.index', $user->currentTeam));

    $updated = $todo->fresh();

    expect($updated->completed_at?->toDateTimeString())->toBe('2026-09-28 16:00:00')
        ->and($updated->due_on?->toDateString())->toBe('2026-10-01')
        ->and($updated->remind_on?->toDateString())->toBe('2026-09-29');
});

test('marking a finished to-do done again keeps when it was finished', function () {
    $user = User::factory()->create();
    $todo = Todo::factory()->for($user->currentTeam)->create([
        'completed_at' => '2026-09-01 09:00:00',
    ]);

    $this->travelTo('2026-09-28 16:00:00');

    $this->actingAs($user)
        ->patch(route('todos.update', [$user->currentTeam, $todo]), [
            'completed' => true,
        ])
        ->assertRedirect(route('todos.index', $user->currentTeam));

    expect($todo->fresh()->completed_at?->toDateTimeString())->toBe('2026-09-01 09:00:00');
});

test('a teammate can reopen a finished to-do', function () {
    $user = User::factory()->create();
    $todo = Todo::factory()->for($user->currentTeam)->completed()->create();

    $this->actingAs($user)
        ->patch(route('todos.update', [$user->currentTeam, $todo]), [
            'completed' => false,
        ])
        ->assertRedirect(route('todos.index', $user->currentTeam));

    expect($todo->fresh()->completed_at)->toBeNull();
});

test('marking a to-do done only accepts true or false', function () {
    $user = User::factory()->create();
    $todo = Todo::factory()->for($user->currentTeam)->create();

    $this->actingAs($user)
        ->patch(route('todos.update', [$user->currentTeam, $todo]), [
            'completed' => 'maybe',
        ])
        ->assertSessionHasErrors(['completed' => 'Choose whether the to-do is done.']);

    expect($todo->fresh()->completed_at)->toBeNull();
});

test('a teammate can delete a to-do', function () {
    $user = User::factory()->create();
    $todo = Todo::factory()->for($user->currentTeam)->create();

    $this->actingAs($user)
        ->delete(route('todos.destroy', [$user->currentTeam, $todo]))
        ->assertRedirect(route('todos.index', $user->currentTeam));

    $this->assertModelMissing($todo);
});

test('a to-do from another shop is not found', function () {
    $user = User::factory()->create();
    $foreign = Todo::factory()->create(['body' => 'Foreign shop task']);

    $this->actingAs($user)
        ->patch(route('todos.update', [$user->currentTeam, $foreign]), [
            'body' => 'Hijacked',
        ])
        ->assertNotFound();

    $this->actingAs($user)
        ->delete(route('todos.destroy', [$user->currentTeam, $foreign]))
        ->assertNotFound();

    expect($foreign->fresh()->body)->toBe('Foreign shop task');
});

test('only a shop member may change a to-do', function () {
    $member = User::factory()->create();
    $todo = Todo::factory()->for($member->currentTeam)->create();
    $outsider = User::factory()->create();

    expect($member->can('update', $todo))->toBeTrue()
        ->and($member->can('delete', $todo))->toBeTrue()
        ->and($outsider->can('update', $todo))->toBeFalse()
        ->and($outsider->can('delete', $todo))->toBeFalse();
});
