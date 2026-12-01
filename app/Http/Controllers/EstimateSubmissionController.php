<?php

namespace App\Http\Controllers;

use App\Actions\Submissions\CreateSubmission;
use App\Enums\CardStatus;
use App\Enums\EstimateDecision;
use App\Enums\EstimateStatus;
use App\Enums\RateType;
use App\Models\Estimate;
use App\Models\Inquiry;
use App\Models\Submission;
use App\Models\Team;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class EstimateSubmissionController extends Controller
{
    public function store(Request $request, Team $current_team, Estimate $estimate, CreateSubmission $create): RedirectResponse
    {
        Gate::authorize('view', $estimate);
        Gate::authorize('create', Submission::class);

        $submission = DB::transaction(function () use ($current_team, $estimate, $request, $create): Submission {
            $estimate = $current_team->estimates()->lockForUpdate()->findOrFail($estimate->id);
            $existing = $current_team->submissions()->whereBelongsTo($estimate)->first();
            if ($existing !== null) {
                return $existing;
            }

            $items = $estimate->items()->where('decision', EstimateDecision::Approved)->get();
            if ($estimate->status !== EstimateStatus::Responded || $items->isEmpty()) {
                throw ValidationException::withMessages(['estimate' => 'The customer must approve at least one quoted repair before intake.']);
            }

            if ($estimate->needsIntakeWaiver()) {
                $request->validate(['service_waiver_id' => ['required', 'integer']]);
                $waiver = $estimate->matchingIntakeWaivers()->whereKey($request->integer('service_waiver_id'))->lockForUpdate()->first();
                if ($waiver === null) {
                    throw ValidationException::withMessages(['service_waiver_id' => 'Choose a signed waiver for the email address on this estimate.']);
                }
                $estimate->waiver()->associate($waiver);
                $estimate->save();
            } else {
                $waiver = $current_team->serviceWaivers()->whereKey($estimate->service_waiver_id)->whereNotNull('signed_at')->lockForUpdate()->first();
            }
            if ($waiver?->customer_id === null || ! $current_team->customers()->whereKey($waiver->customer_id)->exists()) {
                throw ValidationException::withMessages(['estimate' => 'Link a signed waiver to the customer before starting this submission.']);
            }

            if (($estimate->inquiry_id === null || ! Inquiry::enabled())
                && mb_strtolower(trim((string) $waiver->signer_email)) !== mb_strtolower(trim((string) $estimate->customer_email))) {
                throw ValidationException::withMessages(['estimate' => 'The signed waiver must match the email address on this estimate.']);
            }

            if (Inquiry::enabled() && $estimate->inquiry_id !== null && ! $current_team->inquiries()->whereKey($estimate->inquiry_id)
                ->whereNotNull('confirmed_at')->where('service_waiver_id', $waiver->id)->where('customer_id', $waiver->customer_id)->exists()) {
                throw ValidationException::withMessages(['estimate' => 'Confirm the waiver and customer on the source inquiry before intake.']);
            }

            $submission = $create->handle($current_team, $this->authenticatedUser($request), $waiver->customer_id, $estimate->customer_note);
            $submission->estimate()->associate($estimate);
            $submission->save();

            foreach ($items as $item) {
                $submission->cards()->create([
                    'estimate_item_id' => $item->id,
                    'catalog_card_id' => $item->catalog_card_id,
                    'name' => $item->name,
                    'tcg' => $item->tcg,
                    'collector_number' => $item->collector_number,
                    'status' => CardStatus::Pending,
                    'rate_type' => RateType::Flat,
                    'fee_is_manual' => true,
                    'estimated_fee' => number_format($item->fee_cents / 100, 2, '.', ''),
                ]);
            }

            return $submission;
        }, attempts: 3);

        return to_route('submissions.show', [$current_team, $submission]);
    }
}
