<?php

namespace App\Http\Controllers;

use App\Enums\CardStatus;
use App\Enums\SubmissionStatus;
use App\Http\Requests\StoreCardRequest;
use App\Http\Requests\UpdateCardRequest;
use App\Models\Card;
use App\Models\Submission;
use App\Models\Team;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

class CardController extends Controller
{
    public function store(StoreCardRequest $request, Team $current_team, Submission $submission): RedirectResponse
    {
        Gate::authorize('update', $submission);

        DB::transaction(function () use ($request, $current_team, $submission): void {
            $card = $submission->cards()->make([
                ...$request->validated(),
                'status' => $request->validated('status', CardStatus::Pending->value),
                'fee_is_manual' => $request->feeIsManual(),
            ]);

            $card->applyShopRate($current_team->businessSettings);
            $card->save();

            $this->startWorkIfNeeded($submission, $card);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Card added.')]);

        return back();
    }

    public function update(UpdateCardRequest $request, Team $current_team, Submission $submission, Card $card): RedirectResponse
    {
        Gate::authorize('update', $card);

        DB::transaction(function () use ($request, $current_team, $submission, $card): void {
            $card->fill([
                ...$request->validated(),
                'fee_is_manual' => $request->feeIsManual(),
            ]);

            $card->applyShopRate($current_team->businessSettings);
            $card->save();

            $this->startWorkIfNeeded($submission, $card);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Card updated.')]);

        return back();
    }

    public function destroy(Team $current_team, Submission $submission, Card $card): RedirectResponse
    {
        Gate::authorize('delete', $card);

        $card->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Card removed.')]);

        return back();
    }

    /**
     * Starting work on any card moves a pending submission into progress.
     */
    private function startWorkIfNeeded(Submission $submission, Card $card): void
    {
        if ($submission->status === SubmissionStatus::Pending && $card->status->requiresSignedWaiver()) {
            $submission->update(['status' => SubmissionStatus::InProgress]);
        }
    }
}
