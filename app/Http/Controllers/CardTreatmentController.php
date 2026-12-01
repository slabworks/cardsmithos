<?php

namespace App\Http\Controllers;

use App\Enums\CardStatus;
use App\Enums\SubmissionStatus;
use App\Http\Requests\StoreCardTreatmentRequest;
use App\Http\Requests\UpdateCardTreatmentRequest;
use App\Models\Card;
use App\Models\CardTreatment;
use App\Models\Submission;
use App\Models\Team;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class CardTreatmentController extends Controller
{
    public function store(StoreCardTreatmentRequest $request, Team $current_team, Submission $submission, Card $card): RedirectResponse
    {
        Gate::authorize('update', $card);

        DB::transaction(function () use ($request, $submission, $card): void {
            $submission = Submission::query()->lockForUpdate()->findOrFail($submission->id);
            $card = Card::query()->lockForUpdate()->findOrFail($card->id);

            if (! $submission->hasSignedWaiver()) {
                throw ValidationException::withMessages(['stage' => 'The customer must sign the service waiver before treatment can start.']);
            }

            if (! in_array($card->status, [CardStatus::Pending, CardStatus::InProgress], true)
                || ! in_array($submission->status, [SubmissionStatus::Pending, SubmissionStatus::InProgress], true)) {
                throw ValidationException::withMessages(['stage' => 'Reopen the card and submission before starting treatment.']);
            }

            $card->treatments()->whereNull('ended_at')->update(['ended_at' => now()]);
            $card->treatments()->create([
                'stage' => $request->validated('stage'),
                'notes' => $request->validated('notes'),
                'user_id' => $this->authenticatedUser($request)->id,
                'started_at' => now(),
                'remind_at' => $request->filled('reminder_minutes') ? now()->addMinutes($request->integer('reminder_minutes')) : null,
            ]);
            $card->update(['status' => CardStatus::InProgress]);

            if ($submission->status === SubmissionStatus::Pending) {
                $submission->update(['status' => SubmissionStatus::InProgress]);
            }
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Treatment started.')]);

        return back();
    }

    public function update(UpdateCardTreatmentRequest $request, Team $current_team, Submission $submission, Card $card, CardTreatment $treatment): RedirectResponse
    {
        Gate::authorize('update', $card);

        DB::transaction(function () use ($request, $card, $treatment): void {
            Card::query()->lockForUpdate()->findOrFail($card->id);
            $treatment = CardTreatment::query()->lockForUpdate()->findOrFail($treatment->id);

            if ($treatment->ended_at !== null) {
                throw ValidationException::withMessages(['action' => 'This treatment has already ended. Refresh to see the current stage.']);
            }

            match ($request->validated('action')) {
                'finish' => $treatment->update(['ended_at' => now()]),
                'reschedule' => $treatment->update([
                    'remind_at' => now()->addMinutes($request->integer('reminder_minutes')),
                    'reminder_sent_at' => null,
                ]),
                'cancel_reminder' => $treatment->update(['remind_at' => null, 'reminder_sent_at' => null]),
                default => throw ValidationException::withMessages(['action' => 'Choose a valid treatment action.']),
            };
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Treatment updated.')]);

        return back();
    }
}
