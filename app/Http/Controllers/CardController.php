<?php

namespace App\Http\Controllers;

use App\Enums\CardStatus;
use App\Enums\CustomerCardStatus;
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
                ...$request->safe()->except(['customer_status', 'customer_steps_taken', 'customer_discussion']),
                'fee_is_manual' => $request->feeIsManual(),
            ]);

            $card->applyShopRate($current_team->businessSettings);
            $card->save();

            $this->syncCustomerUpdate($card, $request);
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

    private function syncCustomerUpdate(Card $card, UpdateCardRequest $request): void
    {
        if (! $request->exists('customer_status')
            && ! $request->exists('customer_steps_taken')
            && ! $request->exists('customer_discussion')) {
            return;
        }

        $card->customerUpdate()->updateOrCreate(
            [],
            [
                'status' => $request->validated('customer_status') ?? CustomerCardStatus::Pending->value,
                'steps_taken' => $request->validated('customer_steps_taken'),
                'discussion' => $request->validated('customer_discussion'),
            ],
        );
    }

    /**
     * Starting work on any card moves a pending submission into progress.
     */
    private function startWorkIfNeeded(Submission $submission, Card $card): void
    {
        if (
            $submission->status === SubmissionStatus::Pending
            && $card->status->requiresSignedWaiver()
            && $submission->hasSignedWaiver()
        ) {
            $submission->update(['status' => SubmissionStatus::InProgress]);
        }
    }
}
