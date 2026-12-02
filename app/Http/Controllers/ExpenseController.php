<?php

namespace App\Http\Controllers;

use App\Enums\ExpenseCategory;
use App\Http\Requests\StoreExpenseRequest;
use App\Http\Requests\UpdateExpenseRequest;
use App\Models\Expense;
use App\Models\Team;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class ExpenseController extends Controller
{
    public function index(Request $request, Team $current_team): Response
    {
        Gate::authorize('viewAny', Expense::class);

        $category = ExpenseCategory::tryFrom((string) $request->query('category', ''));
        $month = $this->parseMonth($request->query('month'));

        $query = $current_team->expenses()
            ->when($category, fn ($inner) => $inner->where('category', $category))
            ->when($month, fn ($inner, Carbon $month) => $inner->whereBetween('occurred_at', [$month->startOfMonth()->toDateString(), $month->endOfMonth()->toDateString()]));

        $total = (clone $query)->sum('amount');

        $byCategory = (clone $query)
            ->selectRaw('category, SUM(amount) as total')
            ->groupBy('category')
            ->pluck('total', 'category')
            ->map(fn ($sum, string $key) => [
                'category' => $key,
                'label' => ExpenseCategory::from($key)->label(),
                'color' => ExpenseCategory::from($key)->color(),
                'total' => number_format(is_numeric($sum) ? (float) $sum : 0.0, 2, '.', ''),
            ])
            ->values();

        $expenses = $query
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (Expense $expense) => $this->expensePayload($expense));

        return Inertia::render('expenses/index', [
            'expenses' => $expenses,
            'summary' => [
                'total' => number_format((float) $total, 2, '.', ''),
                'byCategory' => $byCategory,
            ],
            'filters' => [
                'category' => $category?->value,
                'month' => $month?->format('Y-m'),
            ],
            'categories' => ExpenseCategory::options(),
            'currency' => $current_team->businessSettings?->currency->value ?? 'USD',
        ]);
    }

    public function create(): Response
    {
        Gate::authorize('create', Expense::class);

        return Inertia::render('expenses/create', [
            'categories' => ExpenseCategory::options(),
        ]);
    }

    public function store(StoreExpenseRequest $request, Team $current_team): RedirectResponse
    {
        Gate::authorize('create', Expense::class);

        $current_team->expenses()->create([
            ...$request->validated(),
            'user_id' => $this->authenticatedUser($request)->id,
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Expense recorded.')]);

        return to_route('expenses.index', ['current_team' => $current_team->slug]);
    }

    public function edit(Team $current_team, Expense $expense): Response
    {
        Gate::authorize('update', $expense);

        return Inertia::render('expenses/edit', [
            'expense' => $this->expensePayload($expense),
            'categories' => ExpenseCategory::options(),
        ]);
    }

    public function update(UpdateExpenseRequest $request, Team $current_team, Expense $expense): RedirectResponse
    {
        Gate::authorize('update', $expense);

        $expense->update($request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Expense updated.')]);

        return to_route('expenses.index', ['current_team' => $current_team->slug]);
    }

    public function destroy(Team $current_team, Expense $expense): RedirectResponse
    {
        Gate::authorize('delete', $expense);

        $expense->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Expense deleted.')]);

        return to_route('expenses.index', ['current_team' => $current_team->slug]);
    }

    /**
     * @return array<string, mixed>
     */
    private function expensePayload(Expense $expense): array
    {
        return [
            'id' => $expense->team_number,
            'description' => $expense->description,
            'amount' => $expense->amount,
            'category' => $expense->category->value,
            'categoryLabel' => $expense->category->label(),
            'categoryColor' => $expense->category->color(),
            'occurred_at' => $expense->occurred_at->toDateString(),
            'notes' => $expense->notes,
        ];
    }

    private function parseMonth(mixed $value): ?Carbon
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}$/', $value)) {
            return null;
        }

        return Carbon::createFromFormat('Y-m', $value) ?: null;
    }
}
