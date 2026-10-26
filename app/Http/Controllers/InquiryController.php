<?php

namespace App\Http\Controllers;

use App\Actions\Inquiries\ConfirmInquiryWaiver;
use App\Http\Controllers\Concerns\PresentsShopResources;
use App\Models\CatalogCard;
use App\Models\Inquiry;
use App\Models\Media;
use App\Models\Team;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class InquiryController extends Controller
{
    use PresentsShopResources;

    public function index(Team $current_team): Response
    {
        Gate::authorize('viewAny', Inquiry::class);

        return Inertia::render('inquiries/index', [
            'inquiries' => $current_team->inquiries()->latest('id')->paginate(25)
                ->through(fn (Inquiry $inquiry) => [
                    'id' => $inquiry->id,
                    'name' => $inquiry->name,
                    'email' => $inquiry->email,
                    'cardCount' => count($inquiry->cards),
                    'confirmed' => $inquiry->confirmed_at !== null,
                    'createdAt' => $inquiry->created_at->toISOString(),
                ]),
        ]);
    }

    public function show(Team $current_team, Inquiry $inquiry): Response
    {
        Gate::authorize('view', $inquiry);
        $inquiry->load(['media', 'customer', 'waiver']);
        $catalog = CatalogCard::query()->whereIn('id', array_filter(array_column($inquiry->cards, 'catalog_card_id')))
            ->get()->keyBy('id');

        return Inertia::render('inquiries/show', [
            'inquiry' => [
                'id' => $inquiry->id,
                'name' => $inquiry->name,
                'email' => $inquiry->email,
                'instagramHandle' => $inquiry->instagram_handle,
                'confirmed' => $inquiry->confirmed_at !== null,
                'waiverId' => $inquiry->service_waiver_id,
                'customer' => $inquiry->customer?->only(['id', 'name']),
                'cards' => collect($inquiry->cards)->map(function (array $card, int $index) use ($inquiry, $catalog): array {
                    return [...$card,
                        'imageUrl' => $catalog->get($card['catalog_card_id'] ?? null)?->imageUrl(),
                        'photos' => $inquiry->media->filter(fn (Media $media) => (int) $media->getCustomProperty('card_index') === $index)
                            ->map(fn (Media $media) => [
                                'id' => $media->id,
                                'url' => $this->cardPhotoUrl($media),
                            ])->values(),
                    ];
                }),
            ],
            'waivers' => $current_team->serviceWaivers()->whereNotNull('signed_at')
                ->whereRaw('LOWER(TRIM(signer_email)) = ?', [$inquiry->email])
                ->latest('signed_at')->get(['id', 'signer_name', 'signed_at', 'customer_id']),
            'customers' => $current_team->customers()->whereRaw('LOWER(TRIM(email)) = ?', [$inquiry->email])
                ->get(['id', 'name']),
            'estimates' => $inquiry->service_waiver_id === null ? [] : $current_team->estimates()
                ->where('service_waiver_id', $inquiry->service_waiver_id)->get(['id', 'status']),
        ]);
    }

    public function confirm(Request $request, Team $current_team, Inquiry $inquiry, ConfirmInquiryWaiver $confirm): RedirectResponse
    {
        Gate::authorize('update', $inquiry);
        $data = $request->validate([
            'service_waiver_id' => ['required', 'integer'],
            'customer_id' => ['nullable', 'integer'],
        ]);
        $confirm->handle($inquiry, $data['service_waiver_id'], $data['customer_id'] ?? null, $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Inquiry, waiver, and customer linked.']);

        return back();
    }
}
