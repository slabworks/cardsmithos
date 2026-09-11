<?php

use App\Enums\ExpenseCategory;
use App\Models\Expense;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('a teammate sees only their shop expenses with a total and per-category summary', function () {
    $user = User::factory()->create();
    $team = $user->currentTeam;
    Expense::factory()->for($team)->create(['amount' => '10.00', 'category' => ExpenseCategory::Supplies, 'occurred_at' => '2026-09-01']);
    Expense::factory()->for($team)->create(['amount' => '5.50', 'category' => ExpenseCategory::Shipping, 'occurred_at' => '2026-09-02']);
    Expense::factory()->create(['amount' => '999.00']);

    $this->actingAs($user)
        ->get(route('expenses.index', $team))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('expenses/index')
            ->has('expenses.data', 2)
            ->where('summary.total', '15.50')
            ->has('summary.byCategory', 2));
});

test('expenses can be filtered by category and month', function () {
    $user = User::factory()->create();
    $team = $user->currentTeam;
    Expense::factory()->for($team)->create(['amount' => '10.00', 'category' => ExpenseCategory::Supplies, 'occurred_at' => '2026-09-01']);
    Expense::factory()->for($team)->create(['amount' => '20.00', 'category' => ExpenseCategory::Supplies, 'occurred_at' => '2026-08-15']);
    Expense::factory()->for($team)->create(['amount' => '30.00', 'category' => ExpenseCategory::Software, 'occurred_at' => '2026-09-05']);

    $this->actingAs($user)
        ->get(route('expenses.index', [$team, 'category' => 'supplies', 'month' => '2026-09']))
        ->assertInertia(fn (Assert $page) => $page
            ->has('expenses.data', 1)
            ->where('summary.total', '10.00')
            ->where('filters.category', 'supplies')
            ->where('filters.month', '2026-09'));
});

test('a teammate can record an expense', function () {
    $user = User::factory()->create();
    $team = $user->currentTeam;

    $this->actingAs($user)
        ->post(route('expenses.store', $team), [
            'description' => 'Microfiber cloths',
            'amount' => '18.99',
            'category' => 'supplies',
            'occurred_at' => '2026-09-10',
            'notes' => 'Amazon',
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('expenses.index', $team));

    $expense = Expense::query()->firstOrFail();

    expect($expense->team_id)->toBe($team->id)
        ->and($expense->user_id)->toBe($user->id)
        ->and($expense->amount)->toBe('18.99')
        ->and($expense->category)->toBe(ExpenseCategory::Supplies);
});

test('expenses are validated', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->post(route('expenses.store', $user->currentTeam), [
            'description' => '',
            'amount' => '0',
            'category' => 'lunch',
            'occurred_at' => 'someday',
        ])
        ->assertSessionHasErrors(['description', 'amount', 'category', 'occurred_at']);
});

test('a teammate can update and delete an expense', function () {
    $user = User::factory()->create();
    $expense = Expense::factory()->for($user->currentTeam)->create();

    $this->actingAs($user)
        ->patch(route('expenses.update', [$user->currentTeam, $expense]), [
            'description' => 'Updated',
            'amount' => '1.00',
            'category' => 'other',
            'occurred_at' => '2026-09-01',
        ])
        ->assertRedirect(route('expenses.index', $user->currentTeam));

    expect($expense->fresh()->description)->toBe('Updated');

    $this->actingAs($user)
        ->delete(route('expenses.destroy', [$user->currentTeam, $expense]))
        ->assertRedirect(route('expenses.index', $user->currentTeam));

    $this->assertModelMissing($expense);
});

test('an expense from another shop is not found', function () {
    $user = User::factory()->create();
    $foreign = Expense::factory()->create();

    $this->actingAs($user)
        ->get(route('expenses.edit', [$user->currentTeam, $foreign]))
        ->assertNotFound();

    $this->actingAs($user)
        ->delete(route('expenses.destroy', [$user->currentTeam, $foreign]))
        ->assertNotFound();

    $this->assertModelExists($foreign);
});
