<?php

namespace App\Http\Controllers;

use App\Enums\Currency;
use App\Http\Requests\UpdateBusinessSettingsRequest;
use App\Http\Requests\UpdateMailingAddressRequest;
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
