<?php

namespace App\Http\Controllers;

use App\Actions\Waivers\EmailShippingInstructions;
use App\Catalog\CatalogGames;
use App\Catalog\SearchCatalogCards;
use App\Enums\EstimateDecision;
use App\Enums\EstimateStatus;
use App\Enums\Tcg;
use App\Http\Requests\SignWaiverRequest;
use App\Models\Estimate;
use App\Models\EstimateItem;
use App\Models\Inquiry;
use App\Models\ServiceWaiver;
use App\Notifications\Waivers\WaiverSigned;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Public, signed-URL waiver signing for customers. No authentication.
 */
class WaiverController extends Controller
{
    public function show(ServiceWaiver $serviceWaiver): Response
    {
        $serviceWaiver->load([
            'customer' => fn ($query) => $query->where('team_id', $serviceWaiver->team_id),
            'team.businessSettings',
        ]);

        $settings = $serviceWaiver->team->businessSettings;
        $inquiry = ! Inquiry::enabled() || $serviceWaiver->isSigned() || $serviceWaiver->customer_id !== null ? null
            : $serviceWaiver->inquiries()->where('team_id', $serviceWaiver->team_id)->whereNull('confirmed_at')->first();
        $quote = $serviceWaiver->isSigned() || $serviceWaiver->isExpired() ? null : $this->directEstimate($serviceWaiver);
        if ($inquiry !== null) {
            $estimates = $inquiry->estimates()->where('team_id', $serviceWaiver->team_id)
                ->where('status', EstimateStatus::Responded)->limit(2)->get();
            $quote = $estimates->count() === 1 ? $estimates->sole() : null;
        }
        $suggestedCards = $quote?->items()->where('decision', EstimateDecision::Approved)
            ->with('catalogCard:id,image_path')->get()
            ->map(fn (EstimateItem $item): array => [
                'catalog_card_id' => $item->catalog_card_id,
                'imageUrl' => $item->catalogCard?->imageUrl(),
                'name' => $item->name,
                'tcg' => $item->tcg->value,
                'collector_number' => $item->collector_number,
                'set_name' => $item->set_name,
                'notes' => $inquiry !== null ? ($item->inquiry_details['notes'] ?? null) : null,
            ])->all() ?? [];

        return Inertia::render('waiver/show', [
            'waiver' => [
                'cards' => $serviceWaiver->card_roster ?? [],
                'isSigned' => $serviceWaiver->isSigned(),
                'isExpired' => $serviceWaiver->isExpired(),
                'expiresAt' => $serviceWaiver->expires_at->toISOString(),
                'signedAt' => $serviceWaiver->signed_at?->toISOString(),
                'signerName' => $serviceWaiver->signer_name,
                'shippingInstructionsSent' => $serviceWaiver->shipping_instructions_sent_at !== null,
                'agreementText' => $serviceWaiver->agreementText(),
            ],
            'shop' => [
                'logoUrl' => $settings?->logoUrl(),
                'name' => $settings->company_name ?? $serviceWaiver->team->name,
                'contactEmail' => $settings?->contact_email,
            ],
            'customer' => $serviceWaiver->customer ? [
                'name' => $serviceWaiver->customer->name,
                'email' => $serviceWaiver->customer->email,
            ] : null,
            'inquiryContact' => $inquiry?->only(['name', 'email']),
            'estimateContact' => $quote !== null && $inquiry === null ? [
                'name' => filled($quote->signer_name) ? $quote->signer_name : $quote->customer_name,
                'email' => $quote->customer_email,
            ] : null,
            'suggestedCards' => $suggestedCards,
            'tcgs' => Tcg::options(),
            'catalogGames' => CatalogGames::enabled(),
            'searchUrl' => $serviceWaiver->isSigned() || $serviceWaiver->isExpired()
                ? null
                : $serviceWaiver->signedUrlFor('waiver.cards.search'),
            'signUrl' => $serviceWaiver->isSigned() || $serviceWaiver->isExpired()
                ? null
                : $serviceWaiver->signedUrlFor('waiver.sign'),
        ]);
    }

    public function searchCards(Request $request, ServiceWaiver $serviceWaiver, SearchCatalogCards $search): JsonResponse
    {
        abort_if($serviceWaiver->isSigned() || $serviceWaiver->isExpired(), 410);

        $request->validate([
            'q' => ['required', 'string', 'max:255'],
            'tcg' => ['required', 'string', 'max:50'],
        ]);

        return response()->json(['cards' => $search->handle($request->string('tcg')->toString(), $request->string('q')->toString())]);
    }

    public function sign(SignWaiverRequest $request, ServiceWaiver $serviceWaiver, EmailShippingInstructions $emailShippingInstructions): RedirectResponse
    {
        $serviceWaiver = DB::transaction(function () use ($serviceWaiver, $request): ServiceWaiver {
            $serviceWaiver = ServiceWaiver::query()->lockForUpdate()->findOrFail($serviceWaiver->id);
            abort_if($serviceWaiver->isSigned(), 410, 'This waiver has already been signed.');
            abort_if($serviceWaiver->isExpired(), 410, 'This waiver link has expired.');

            $email = $serviceWaiver->pendingInquiryEmail() ?? $this->directEstimate($serviceWaiver)?->customer_email;
            if ($email !== null && mb_strtolower(trim($email)) !== mb_strtolower($request->string('signer_email')->trim()->toString())) {
                throw ValidationException::withMessages(['signer_email' => 'Use the email address you gave the shop.']);
            }

            $cards = $request->validated('cards', []);

            $serviceWaiver->update([
                'card_roster' => array_map(fn (array $card): array => [
                    'name' => $card['card_name'],
                    ...Arr::except($card, ['card_name']),
                ], is_array($cards) ? array_filter($cards, is_array(...)) : []),
                'signed_at' => now(),
                'signer_name' => $request->validated('signer_name'),
                'signer_email' => $request->validated('signer_email'),
                'signer_ip' => $request->ip(),
                'signer_user_agent' => substr((string) $request->userAgent(), 0, 1000),
                'agreement_text' => $serviceWaiver->agreementText(),
            ]);

            return $serviceWaiver;
        });

        $serviceWaiver->team->owner()?->notify(new WaiverSigned($serviceWaiver));

        $serviceWaiver->load('team.businessSettings');

        if ($serviceWaiver->team->businessSettings->sends_shipping_instructions_on_sign ?? true) {
            $emailShippingInstructions->handle($serviceWaiver);
        }

        return redirect($serviceWaiver->signedUrlFor('waiver.show'));
    }

    private function directEstimate(ServiceWaiver $waiver): ?Estimate
    {
        if ($waiver->customer_id === null) {
            return null;
        }

        $estimates = $waiver->estimates()->where('team_id', $waiver->team_id)->whereNull('inquiry_id')
            ->where('status', EstimateStatus::Responded)
            ->whereHas('items', fn ($items) => $items->where('decision', EstimateDecision::Approved))
            ->limit(2)->get();

        return $estimates->count() === 1 ? $estimates->sole() : null;
    }
}
