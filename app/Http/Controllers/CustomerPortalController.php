<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\PresentsShopResources;
use App\Models\Card;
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
            'cards' => fn ($query) => $query->with(['media', 'customerUpdate'])->orderBy('id'),
        ]);

        $settings = $submission->team->businessSettings;

        return Inertia::render('portal/show', [
            'shop' => [
                'name' => $settings?->company_name ?? $submission->team->name,
                'contactEmail' => $settings?->contact_email,
            ],
            'customer' => [
                'name' => $submission->customer->name,
            ],
            'submission' => [
                'status' => $submission->status->value,
                'statusLabel' => $submission->status->label(),
                'statusColor' => $submission->status->color(),
                'createdAt' => $submission->created_at?->toISOString(),
            ],
            'cards' => $submission->cards
                ->map(fn (Card $card) => $this->portalCardPayload($card))
                ->values(),
        ]);
    }
}
