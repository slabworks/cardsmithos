<?php

namespace App\Http\Controllers\Concerns;

use App\Enums\CardIssue;
use App\Models\Estimate;
use App\Models\EstimateItem;
use App\Models\Media;

trait PresentsEstimates
{
    use PresentsShopResources;

    /** @return array<string, mixed> */
    protected function estimatePayload(Estimate $estimate): array
    {
        $estimate->loadMissing('inquiry.media');

        return [
            'id' => $estimate->id,
            'inquiryId' => $estimate->inquiry_id,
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
                'feeCents' => $item->fee_cents,
                'decision' => $item->decision?->value,
                'inquiryDetails' => $this->estimateInquiryDetails($estimate, $item),
            ])->values(),
        ];
    }

    /** @return array<string, mixed>|null */
    private function estimateInquiryDetails(Estimate $estimate, EstimateItem $item): ?array
    {
        $details = $item->inquiry_details;
        if ($details === null) {
            return null;
        }
        $photos = [];
        foreach ($details['photos'] as $reference) {
            $media = $estimate->inquiry?->media->firstWhere('id', $reference['id']);
            if ($media instanceof Media) {
                $photos[] = ['id' => $media->id, 'url' => $this->cardPhotoUrl($media), 'annotations' => $reference['annotations']];
            }
        }

        return [
            'issueLabels' => array_map(fn (string $issue): string => CardIssue::tryFrom($issue)?->label() ?? $issue, $details['issues']),
            'notes' => $details['notes'],
            'photos' => $photos,
        ];
    }
}
