<?php

namespace App\Http\Controllers;

use App\Enums\Currency;
use App\Http\Requests\UpdateBusinessSettingsRequest;
use App\Http\Requests\UpdateMailingAddressRequest;
use App\Http\Requests\UpdateShopWaiverRequest;
use App\Models\ServiceWaiver;
use App\Models\Team;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class BusinessSettingsController extends Controller
{
    /**
     * Show the shop profile and rates form.
     */
    public function edit(Team $current_team): Response
    {
        $settings = $current_team->settings();

        return Inertia::render('shop/edit', [
            'settings' => $settings->only([
                'company_name',
                'store_slug',
                'bio',
                'hourly_rate',
                'default_fixed_rate',
                'currency',
                'tax_rate',
                'contact_email',
                'contact_phone',
                'instagram_handle',
                'tiktok_handle',
                'country',
                'location_name',
                'mailing_address',
                'is_listed_in_directory',
                'sends_shipping_instructions_on_sign',
            ]),
            'publicUrl' => $settings->store_slug ? route('directory.show', $settings->store_slug) : null,
            'currencies' => Currency::options(),
        ]);
    }

    /**
     * Save the shop profile and rates.
     */
    public function update(UpdateBusinessSettingsRequest $request, Team $current_team): RedirectResponse
    {
        $settings = $current_team->settings();

        Gate::authorize('update', $settings);

        $settings->update($request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Shop settings saved.')]);

        return to_route('shop.edit', ['current_team' => $current_team->slug]);
    }

    public function editWaiver(Team $current_team): Response
    {
        $settings = $current_team->settings();
        Gate::authorize('update', $settings);

        $default = ServiceWaiver::standardAgreementText();

        return Inertia::render('shop/waiver', [
            'agreementText' => $settings->waiver_agreement_text ?? $default,
            'defaultAgreementText' => $default,
        ]);
    }

    public function updateWaiver(UpdateShopWaiverRequest $request, Team $current_team): RedirectResponse
    {
        $settings = $current_team->settings();
        Gate::authorize('update', $settings);

        $text = $request->validated('waiver_agreement_text');
        $settings->update([
            'waiver_agreement_text' => $text === ServiceWaiver::standardAgreementText() ? null : $text,
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Waiver saved.')]);

        return to_route('shop.edit', ['current_team' => $current_team->slug]);
    }

    /**
     * Show the mailing address form. Reached only after password confirmation.
     */
    public function editMailingAddress(Team $current_team): Response
    {
        $settings = $current_team->settings();

        Gate::authorize('update', $settings);

        return Inertia::render('shop/mailing-address', [
            'mailingAddress' => $settings->mailing_address,
        ]);
    }

    /**
     * Save the private mailing address used for incoming packages.
     */
    public function updateMailingAddress(UpdateMailingAddressRequest $request, Team $current_team): RedirectResponse
    {
        $settings = $current_team->settings();

        Gate::authorize('update', $settings);

        $settings->update($request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Mailing address saved.')]);

        return to_route('shop.edit', ['current_team' => $current_team->slug]);
    }
}
