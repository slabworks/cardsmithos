<?php

namespace App\Http\Controllers;

use App\Models\Card;
use App\Models\CardRepairStep;
use App\Models\Submission;
use App\Models\Team;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

class CardRepairStepController extends Controller
{
    public function store(Request $request, Team $current_team, Submission $submission, Card $card): RedirectResponse
    {
        Gate::authorize('update', $card);
        $request->validate(['description' => ['required', 'string', 'max:255']]);
        $card->repairSteps()->create(['description' => $request->string('description')->trim()->toString()]);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Repair step added.')]);

        return back();
    }

    public function update(Request $request, Team $current_team, Submission $submission, Card $card, CardRepairStep $repairStep): RedirectResponse
    {
        Gate::authorize('update', $card);
        $request->validate(['completed' => ['required', 'boolean']]);
        $step = $card->repairSteps()->whereKey($repairStep->id);
        if ($request->boolean('completed')) {
            $step->whereNull('completed_at')->update(['completed_at' => now()]);
        } else {
            $step->whereNotNull('completed_at')->update(['completed_at' => null]);
        }

        return back();
    }

    public function destroy(Team $current_team, Submission $submission, Card $card, CardRepairStep $repairStep): RedirectResponse
    {
        Gate::authorize('update', $card);
        $repairStep->delete();

        return back();
    }
}
