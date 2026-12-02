<?php

namespace App\Http\Controllers;

use App\Actions\Inquiries\ConfirmInquiryWaiver;
use App\Actions\Inquiries\PrepareInquiryWaiver;
use App\Enums\CardIssue;
use App\Http\Controllers\Concerns\PresentsShopResources;
use App\Models\CatalogCard;
use App\Models\Inquiry;
use App\Models\Media;
use App\Models\ServiceWaiver;
use App\Models\Team;
use Illuminate\Database\Eloquent\Builder;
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
                    'id' => $inquiry->team_number,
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
        $inquiry->load([
            'media',
            'customer' => fn ($query) => $query->whereBelongsTo($current_team),
            'waiver' => fn ($query) => $query->whereBelongsTo($current_team),
        ]);
        $catalog = CatalogCard::query()->whereIn('id', array_filter(array_column($inquiry->cards, 'catalog_card_id')))
            ->get()->keyBy('id');

        return Inertia::render('inquiries/show', [
            'inquiry' => [
                'id' => $inquiry->team_number,
                'name' => $inquiry->name,
                'email' => $inquiry->email,
                'confirmed' => $inquiry->confirmed_at !== null,
                'waiverId' => $inquiry->waiver?->team_number,
                'waiverSigningUrl' => $inquiry->waiver?->signingUrl(),
                'waiverLinkExpired' => $inquiry->waiver?->isExpired() ?? false,
                'customer' => $inquiry->customer === null ? null : ['id' => $inquiry->customer->team_number, 'name' => $inquiry->customer->name],
                'cards' => collect($inquiry->cards)->map(function (array $card, int $index) use ($inquiry, $catalog): array {
                    return [...$card,
                        'issueLabels' => array_map(fn (string $issue): string => CardIssue::tryFrom($issue)?->label() ?? $issue, $card['issues'] ?? []),
                        'imageUrl' => $catalog->get($card['catalog_card_id'] ?? null)?->imageUrl(),
                        'photos' => $inquiry->media->filter(fn (Media $media) => $media->inquiryCardIndex() === $index)
                            ->map(fn (Media $media) => [
                                'id' => $media->team_number,
                                'url' => $this->cardPhotoUrl($media),
                                'annotations' => $media->getCustomProperty('annotations', []),
                            ])->values(),
                    ];
                }),
            ],
            'waivers' => $inquiry->matchingSignedWaivers()
                ->latest('signed_at')->get(['team_number as id', 'signer_name', 'signed_at', 'customer_id']),
            'customers' => $current_team->customers()->whereRaw('LOWER(TRIM(email)) = ?', [$inquiry->email])
                ->get(['team_number as id', 'name']),
            'estimates' => $current_team->estimates()->where(function (Builder $query) use ($inquiry): void {
                $query->where('inquiry_id', $inquiry->id);
                if ($inquiry->waiver !== null) {
                    $query->orWhere('service_waiver_id', $inquiry->waiver->id);
                }
            })->select(['team_number as id', 'status'])
                ->withAggregate(['inquiry as inquiry_id' => fn (Builder $query) => $query->whereBelongsTo($current_team)], 'team_number')
                ->latest('id')->get(),
        ]);
    }

    public function prepareWaiver(Team $current_team, Inquiry $inquiry, PrepareInquiryWaiver $prepare): RedirectResponse
    {
        Gate::authorize('update', $inquiry);
        Gate::authorize('create', ServiceWaiver::class);

        $prepare->handle($inquiry);

        return to_route('inquiries.show', [$current_team, $inquiry]);
    }

    public function confirm(Request $request, Team $current_team, Inquiry $inquiry, ConfirmInquiryWaiver $confirm): RedirectResponse
    {
        Gate::authorize('update', $inquiry);
        $request->validate([
            'service_waiver_id' => ['required', 'integer'],
            'customer_id' => ['nullable', 'integer'],
        ]);
        $confirm->handle(
            $inquiry,
            $request->integer('service_waiver_id'),
            $request->filled('customer_id') ? $request->integer('customer_id') : null,
            $this->authenticatedUser($request),
        );
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Inquiry, waiver, and customer linked.']);

        return back();
    }
}
