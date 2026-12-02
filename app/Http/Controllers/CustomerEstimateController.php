<?php

namespace App\Http\Controllers;

use App\Actions\Inquiries\PrepareInquiryWaiver;
use App\Enums\EstimateDecision;
use App\Enums\EstimateStatus;
use App\Http\Controllers\Concerns\PresentsEstimates;
use App\Http\Requests\RespondToEstimateRequest;
use App\Models\Estimate;
use App\Models\Inquiry;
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

        $inquiry = Inquiry::enabled() ? $this->inquiryForWaiver($estimate) : null;
        $waiver = $inquiry?->waiver()->where('team_id', $estimate->team_id)->whereNull('customer_id')->first();
        $canRequestWaiver = $inquiry !== null && $inquiry->service_waiver_id === null && ! $inquiry->matchingSignedWaivers()->exists();

        return Inertia::render('portal/estimate', [
            'shop' => [
                'logoUrl' => $settings->logoUrl(),
                'name' => $settings->company_name ?? $estimate->team->name,
                'contactEmail' => $settings->contact_email,
            ],
            'estimate' => $this->estimatePayload($estimate),
            'canRespond' => $estimate->status === EstimateStatus::Sent && ! $estimate->isExpired(),
            'waiverSigningUrl' => $waiver?->signingUrl(),
            'waiverLinkExpired' => $waiver?->isExpired() ?? false,
            'requestWaiverUrl' => $canRequestWaiver ? route('estimate.waiver', $estimate) : null,
            'respondUrl' => route('estimate.respond', $estimate),
        ]);
    }

    public function waiver(Estimate $estimate, PrepareInquiryWaiver $prepare): RedirectResponse
    {
        abort_if($estimate->published_at === null, 404);
        $inquiry = $this->inquiryForWaiver($estimate);
        if ($inquiry !== null && ($url = $prepare->handle($inquiry)?->signingUrl()) !== null) {
            return redirect()->to($url);
        }

        return to_route('estimate.show', $estimate);
    }

    private function inquiryForWaiver(Estimate $estimate): ?Inquiry
    {
        if ($estimate->status !== EstimateStatus::Responded || ! $estimate->items->contains('decision', EstimateDecision::Approved)) {
            return null;
        }

        $inquiry = $estimate->inquiry;
        if ($inquiry === null || $inquiry->confirmed_at !== null || $inquiry->team_id !== $estimate->team_id
            || $inquiry->email !== mb_strtolower(trim((string) $estimate->customer_email))) {
            return null;
        }

        return $inquiry;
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
                $item = $items->get($row['id']) ?? throw ValidationException::withMessages([
                    'decisions' => 'Approve or decline every card in this estimate.',
                ]);
                $item->update(['decision' => $row['decision']]);
            }

            $estimate->load('items');
            $totals = $estimate->totals(approvedOnly: true);
            $estimate->update([
                'status' => EstimateStatus::Responded,
                'responded_at' => now(),
                'signer_name' => $request->validated('signer_name'),
                'customer_email' => $request->validated('customer_email'),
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
