<?php

namespace App\Http\Controllers;

use App\Enums\CardStatus;
use App\Enums\SubmissionStatus;
use App\Enums\TreatmentStage;
use App\Http\Requests\StoreCardTreatmentRequest;
use App\Http\Requests\UpdateCardTreatmentRequest;
use App\Http\Requests\UpdateTreatmentWorksheetRequest;
use App\Models\Card;
use App\Models\CardTreatment;
use App\Models\Submission;
use App\Models\Team;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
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

            $card->treatments()->whereNull('technique')->whereNull('ended_at')->update(['ended_at' => now()]);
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

    public function worksheet(UpdateTreatmentWorksheetRequest $request, Team $current_team, Submission $submission, Card $card): RedirectResponse
    {
        Gate::authorize('update', $card);

        DB::transaction(function () use ($request, $submission, $card): void {
            $submission = Submission::query()->lockForUpdate()->findOrFail($submission->id);
            $card = Card::query()->lockForUpdate()->findOrFail($card->id);

            if (! $submission->hasSignedWaiver() || ! in_array($card->status, [CardStatus::Pending, CardStatus::InProgress], true)
                || ! in_array($submission->status, [SubmissionStatus::Pending, SubmissionStatus::InProgress], true)) {
                throw ValidationException::withMessages(['steps' => 'An open card, open submission and signed waiver are required.']);
            }

            /** @var array{version: int|string, finish: string, weight?: numeric-string|float|int|null, products: list<string>, steps: list<array{name: string, id?: string, reminder?: int|numeric-string|null, ...}>} $worksheet */
            $worksheet = $request->validated();
            if ($request->integer('version') !== ($card->treatment_worksheet['version'] ?? 0)) {
                throw ValidationException::withMessages(['version' => 'Another teammate updated this worksheet. Reload before saving.']);
            }

            $worksheet['version'] = $request->integer('version') + 1;
            $timers = $card->treatments()->whereNotNull('technique')->whereNull('ended_at');
            $previous = collect($card->treatment_worksheet['steps'] ?? [])->keyBy('name');
            $ids = [];
            foreach ($worksheet['steps'] as &$run) {
                if (! isset($run['id'])) {
                    $run['id'] = $previous->get($run['name'])['id'] ?? (string) Str::uuid();
                    (clone $timers)->whereNull('run_id')->where('technique', $run['name'])->update(['run_id' => $run['id']]);
                }
                $ids[] = $run['id'];
            }
            unset($run);
            if (count(array_unique($ids)) !== count($ids)) {
                throw ValidationException::withMessages(['steps' => 'Each run needs its own identifier.']);
            }
            (clone $timers)->where(fn ($query) => $query->whereNull('run_id')->orWhereNotIn('run_id', $ids))->update(['ended_at' => now()]);
            foreach ($worksheet['steps'] as $index => $step) {
                $minutes = $step['reminder'] ?? null;
                unset($worksheet['steps'][$index]['reminder']);
                if ($minutes === null) {
                    continue;
                }
                (clone $timers)->where('run_id', $ids[$index])->update(['ended_at' => now()]);
                if ((int) $minutes > 0) {
                    $card->treatments()->create([
                        'stage' => TreatmentStage::Technique, 'technique' => $step['name'], 'run_id' => $ids[$index],
                        'user_id' => $this->authenticatedUser($request)->id,
                        'started_at' => now(), 'remind_at' => now()->addMinutes((int) $minutes),
                    ]);
                }
            }
            $card->update(['treatment_worksheet' => $worksheet]);
            if ($worksheet['steps'] !== []) {
                $card->update(['status' => CardStatus::InProgress]);
                if ($submission->status === SubmissionStatus::Pending) {
                    $submission->update(['status' => SubmissionStatus::InProgress]);
                }
            }
        });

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
