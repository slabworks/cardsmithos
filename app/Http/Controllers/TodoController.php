<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreTodoRequest;
use App\Http\Requests\UpdateTodoRequest;
use App\Models\Team;
use App\Models\Todo;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class TodoController extends Controller
{
    public function index(Team $current_team): Response
    {
        Gate::authorize('viewAny', Todo::class);

        $today = now()->toDateString();

        $open = $current_team->todos()
            ->whereNull('completed_at')
            ->orderByRaw('case when due_on is null then 2 when due_on < ? then 0 else 1 end', [$today])
            ->orderBy('due_on')
            ->latest()
            ->orderByDesc('id')
            ->get();

        $completed = $current_team->todos()
            ->whereNotNull('completed_at')
            ->latest('completed_at')
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        return Inertia::render('todos/index', [
            'todos' => $open
                ->concat($completed)
                ->map(fn (Todo $todo) => $this->todoPayload($todo))
                ->values(),
        ]);
    }

    public function store(StoreTodoRequest $request, Team $current_team): RedirectResponse
    {
        Gate::authorize('create', Todo::class);

        $todo = $current_team->todos()->make([
            'body' => $request->validated('body'),
            'user_id' => $this->authenticatedUser($request)->id,
        ]);

        $this->fillSchedule($todo, $request);
        $todo->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('To-do added.')]);

        return to_route('todos.index', ['current_team' => $current_team->slug]);
    }

    public function update(UpdateTodoRequest $request, Team $current_team, Todo $todo): RedirectResponse
    {
        Gate::authorize('update', $todo);

        $validated = $request->validated();

        if (array_key_exists('body', $validated)) {
            $todo->body = $request->string('body')->toString();
        }

        if (array_key_exists('completed', $validated)) {
            $todo->completed_at = $request->boolean('completed')
                ? ($todo->completed_at ?? Carbon::now())
                : null;
        }

        $this->fillSchedule($todo, $request);
        $todo->save();

        if (array_key_exists('body', $validated) || $this->requestIncludesSchedule($validated)) {
            Inertia::flash('toast', ['type' => 'success', 'message' => __('To-do updated.')]);
        }

        return to_route('todos.index', ['current_team' => $current_team->slug]);
    }

    public function destroy(Team $current_team, Todo $todo): RedirectResponse
    {
        Gate::authorize('delete', $todo);

        $todo->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('To-do deleted.')]);

        return to_route('todos.index', ['current_team' => $current_team->slug]);
    }

    /**
     * @return array{id: int, body: string, completed: bool, dueOn: string|null, overdue: bool, dueToday: bool, remindOn: string|null, remindDaysBefore: int|null, reminderSent: bool}
     */
    private function todoPayload(Todo $todo): array
    {
        $today = now()->startOfDay();

        return [
            'id' => $todo->team_number,
            'body' => $todo->body,
            'completed' => $todo->completed_at !== null,
            'dueOn' => $todo->due_on?->toDateString(),
            'overdue' => $todo->due_on !== null && $todo->completed_at === null && $todo->due_on->lt($today),
            'dueToday' => $todo->due_on !== null && $todo->due_on->isSameDay($today),
            'remindOn' => $todo->remind_on?->toDateString(),
            'remindDaysBefore' => $todo->remind_days_before,
            'reminderSent' => $todo->reminder_sent_at !== null,
        ];
    }

    private function fillSchedule(Todo $todo, StoreTodoRequest|UpdateTodoRequest $request): void
    {
        $validated = $request->validated();

        if (! $this->requestIncludesSchedule($validated)) {
            return;
        }

        $mode = array_key_exists('reminder_mode', $validated)
            ? (is_string($validated['reminder_mode']) && $validated['reminder_mode'] !== '' ? $validated['reminder_mode'] : 'none')
            : $this->currentReminderMode($todo);

        $daysBefore = array_key_exists('remind_days_before', $validated)
            ? ($request->filled('remind_days_before') ? $request->integer('remind_days_before') : null)
            : $todo->remind_days_before;

        $todo->applySchedule(
            array_key_exists('due_on', $validated) ? $this->optionalScheduleDate($validated['due_on']) : $todo->due_on?->toDateString(),
            $mode,
            array_key_exists('remind_on', $validated) ? $this->optionalScheduleDate($validated['remind_on']) : $todo->remind_on?->toDateString(),
            $daysBefore,
        );
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private function requestIncludesSchedule(array $validated): bool
    {
        return array_key_exists('due_on', $validated) || array_key_exists('reminder_mode', $validated);
    }

    private function optionalScheduleDate(mixed $date): ?string
    {
        return is_string($date) || is_numeric($date) ? (string) $date : null;
    }

    private function currentReminderMode(Todo $todo): string
    {
        if ($todo->remind_days_before !== null) {
            return 'days_before';
        }

        if ($todo->remind_on !== null) {
            return 'on_date';
        }

        return 'none';
    }
}
