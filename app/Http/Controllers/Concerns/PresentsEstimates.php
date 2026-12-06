<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Estimate;
use App\Models\EstimateItem;
use App\Models\Inquiry;

trait PresentsEstimates
{
    use PresentsShopResources;

    /** @return array<string, mixed> */
    protected function estimatePayload(Estimate $estimate): array
    {
        $inquiry = Inquiry::enabled() ? $estimate->inquiry : null;
        if ($inquiry?->team_id !== $estimate->team_id) {
            $inquiry = null;
        }
        $photos = $inquiry?->getMedia(Inquiry::PHOTOS_COLLECTION)->keyBy('id');

        return [
            'id' => $estimate->id,
            'inquiryId' => $inquiry?->id,
            'status' => $estimate->status->value,
            'statusLabel' => $estimate->status->label(),
            'currency' => $estimate->currency->value,
            'taxBasisPoints' => $estimate->tax_basis_points,
            'customerName' => $estimate->customer_name,
            'customerEmail' => $estimate->customer_email,
            'terms' => $estimate->terms,
            'publishedAt' => $estimate->published_at?->toISOString(),
            'expiresAt' => $estimate->expires_at?->toISOString(),
            'expired' => $estimate->isExpired(),
            'respondedAt' => $estimate->responded_at?->toISOString(),
            'signerName' => $estimate->signer_name,
            'customerNote' => $estimate->customer_note,
            'customerUrl' => $estimate->published_at ? $estimate->customerUrl() : null,
            'totals' => $estimate->totals(),
            'approvedTotals' => [
                'subtotal' => $estimate->approved_subtotal_cents,
                'tax' => $estimate->approved_tax_cents,
                'total' => $estimate->approved_total_cents,
            ],
            'items' => $estimate->items->map(fn (EstimateItem $item) => [
                'id' => $item->id,
                'catalogCardId' => $item->catalog_card_id,
                'imageUrl' => $item->catalogCard?->imageUrl(),
                'name' => $item->name,
                'tcg' => $item->tcg->value,
                'tcgLabel' => $item->tcg->label(),
                'collectorNumber' => $item->collector_number,
                'setName' => $item->set_name,
                'repairNotes' => $item->repair_notes,
                'feeCents' => $item->fee_cents,
                'decision' => $item->decision?->value,
                'inquiryDetails' => $photos === null ? null : $this->estimateInquiryDetails($item, $photos),
            ])->values(),
        ];
    }
}
