<?php

namespace App\Http\Controllers;

use App\Enums\EstimateStatus;
use App\Http\Controllers\Concerns\PresentsEstimates;
use App\Http\Requests\RespondToEstimateRequest;
use App\Models\Estimate;
use App\Notifications\Estimates\EstimateResponded;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class CustomerEstimateController extends Controller
{
    use PresentsEstimates;

    public function show(Estimate $estimate): Response
    {
        abort_if($estimate->published_at === null, 404);
        $estimate->load(['items.catalogCard', 'team.businessSettings']);
        $settings = $estimate->team->settings();

        return Inertia::render('portal/estimate', [
            'shop' => [
                'name' => $settings->company_name ?? $estimate->team->name,
                'contactEmail' => $settings->contact_email,
            ],
            'estimate' => $this->estimatePayload($estimate),
            'canRespond' => $estimate->status === EstimateStatus::Sent && ! $estimate->isExpired(),
            'respondUrl' => route('estimate.respond', $estimate),
        ]);
    }

    public function store(RespondToEstimateRequest $request, Estimate $estimate): RedirectResponse
    {
        DB::transaction(function () use ($request, $estimate): void {
            $estimate = Estimate::query()->lockForUpdate()->findOrFail($estimate->id);
            abort_if($estimate->published_at === null, 404);

            if ($estimate->status === EstimateStatus::Responded) {
                return;
            }

            if ($estimate->status !== EstimateStatus::Sent || $estimate->isExpired()) {
                throw ValidationException::withMessages([
                    'estimate' => 'This estimate is no longer available for approval. Please contact the shop.',
                ]);
            }

            $items = $estimate->items()->get()->keyBy('id');
            $decisions = collect($request->decisions());
            if ($decisions->pluck('id')->sort()->values()->all() !== $items->keys()->sort()->values()->all()) {
                throw ValidationException::withMessages([
                    'decisions' => 'Approve or decline every card in this estimate.',
                ]);
            }

            foreach ($decisions as $row) {
                $items[$row['id']]->update(['decision' => $row['decision']]);
            }

            $estimate->load('items');
            $totals = $estimate->totals(approvedOnly: true);
            $estimate->update([
                'status' => EstimateStatus::Responded,
                'responded_at' => now(),
                'signer_name' => $request->validated('signer_name'),
                'signer_ip' => $request->ip(),
                'signer_user_agent' => mb_substr($request->userAgent() ?? '', 0, 2000),
                'customer_note' => $request->validated('customer_note'),
                'approved_subtotal_cents' => $totals['subtotal'],
                'approved_tax_cents' => $totals['tax'],
                'approved_total_cents' => $totals['total'],
            ]);

            $estimate->load('team');
            $recipient = $estimate->creator;
            if ($recipient === null || ! $recipient->belongsToTeam($estimate->team)) {
                $recipient = $estimate->team->owner();
            }
            $recipient?->notify((new EstimateResponded($estimate))->afterCommit());
        });

        return to_route('estimate.show', $estimate);
    }
}
