<?php

namespace App\Http\Controllers;

use App\Actions\Waivers\EmailShippingInstructions;
use App\Catalog\CatalogGames;
use App\Catalog\SearchCatalogCards;
use App\Enums\Tcg;
use App\Http\Requests\SignWaiverRequest;
use App\Models\ServiceWaiver;
use App\Notifications\Waivers\WaiverSigned;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Public, signed-URL waiver signing for customers. No authentication.
 */
class WaiverController extends Controller
{
    public function show(ServiceWaiver $serviceWaiver): Response
    {
        $serviceWaiver->load(['customer', 'team.businessSettings']);

        $settings = $serviceWaiver->team->businessSettings;

        return Inertia::render('waiver/show', [
            'waiver' => [
                'cards' => $serviceWaiver->card_roster ?? [],
                'isSigned' => $serviceWaiver->isSigned(),
                'isExpired' => $serviceWaiver->isExpired(),
                'expiresAt' => $serviceWaiver->expires_at->toISOString(),
                'signedAt' => $serviceWaiver->signed_at?->toISOString(),
                'signerName' => $serviceWaiver->signer_name,
                'shippingInstructionsSent' => $serviceWaiver->shipping_instructions_sent_at !== null,
                'agreementText' => $serviceWaiver->agreement_text ?? config('cardsmithos.waiver.agreement_text'),
            ],
            'shop' => [
                'name' => $settings->company_name ?? $serviceWaiver->team->name,
                'contactEmail' => $settings?->contact_email,
            ],
            'customer' => $serviceWaiver->customer ? [
                'name' => $serviceWaiver->customer->name,
                'email' => $serviceWaiver->customer->email,
            ] : null,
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

        $data = $request->validate([
            'q' => ['required', 'string', 'max:255'],
            'tcg' => ['required', 'string', 'max:50'],
        ]);

        return response()->json(['cards' => $search->handle($data['tcg'], $data['q'])]);
    }

    public function sign(SignWaiverRequest $request, ServiceWaiver $serviceWaiver, EmailShippingInstructions $emailShippingInstructions): RedirectResponse
    {
        abort_if($serviceWaiver->isSigned(), 410, 'This waiver has already been signed.');
        abort_if($serviceWaiver->isExpired(), 410, 'This waiver link has expired.');

        $serviceWaiver->update([
            'card_roster' => array_map(fn (array $card): array => [
                'name' => $card['card_name'],
                ...Arr::except($card, ['card_name']),
            ], $request->validated('cards', [])),
            'signed_at' => now(),
            'signer_name' => $request->validated('signer_name'),
            'signer_email' => $request->validated('signer_email'),
            'signer_ip' => $request->ip(),
            'signer_user_agent' => substr((string) $request->userAgent(), 0, 1000),
            'agreement_text' => config('cardsmithos.waiver.agreement_text'),
        ]);

        $serviceWaiver->team->owner()?->notify(new WaiverSigned($serviceWaiver));

        $serviceWaiver->load('team.businessSettings');

        if ($serviceWaiver->team->businessSettings->sends_shipping_instructions_on_sign ?? true) {
            $emailShippingInstructions->handle($serviceWaiver);
        }

        return redirect($serviceWaiver->signedUrlFor('waiver.show'));
    }
}
