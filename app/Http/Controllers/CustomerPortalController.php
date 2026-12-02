<?php

namespace App\Http\Controllers;

use App\Enums\ShipmentDirection;
use App\Http\Controllers\Concerns\PresentsShopResources;
use App\Models\Card;
use App\Models\Shipment;
use App\Models\Submission;
use Inertia\Inertia;
use Inertia\Response;

class CustomerPortalController extends Controller
{
    use PresentsShopResources;

    /**
     * Public, token-gated view of a submission's customer-facing progress.
     */
    public function show(Submission $submission): Response
    {
        $submission->load([
            'team.businessSettings',
            'customer',
            'cards' => fn ($query) => $query->with(['media.marks', 'customerUpdate'])->orderBy('id'),
        ]);

        abort_unless($submission->customer->team_id === $submission->team_id, 404);

        $settings = $submission->team->settings();

        return Inertia::render('portal/show', [
            'shop' => [
                'logoUrl' => $settings->logoUrl(),
                'name' => $settings->company_name ?? $submission->team->name,
                'contactEmail' => $settings->contact_email,
            ],
            'customer' => [
                'name' => $submission->customer->name,
            ],
            'submission' => [
                'id' => $submission->team_number,
                'status' => $submission->status->value,
                'statusLabel' => $submission->status->label(),
                'statusColor' => $submission->status->color(),
                'createdAt' => $submission->created_at?->toISOString(),
            ],
            'returns' => $submission->shipments()
                ->where('direction', ShipmentDirection::Outbound)
                ->where('shipped_at', '<', today()->addDay()->toDateString())
                ->orderByDesc('shipped_at')
                ->orderByDesc('id')
                ->get(['id', 'team_number', 'shipped_at', 'carrier', 'tracking_number'])
                ->map(fn (Shipment $shipment) => [
                    'id' => $shipment->team_number,
                    'shippedOn' => $shipment->shipped_at?->toDateString(),
                    'carrier' => $shipment->carrier?->label(),
                    'trackingNumber' => $shipment->tracking_number,
                ]),
            'cards' => $submission->cards
                ->map(fn (Card $card) => $this->portalCardPayload($card))
                ->values(),
        ]);
    }
}
