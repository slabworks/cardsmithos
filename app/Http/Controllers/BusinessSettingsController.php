<?php

namespace App\Http\Controllers;

use App\Enums\Currency;
use App\Http\Requests\UpdateBusinessSettingsRequest;
use App\Http\Requests\UpdateMailingAddressRequest;
use App\Http\Requests\UpdateShopWaiverRequest;
use App\Models\BusinessSettings;
use App\Models\Media;
use App\Models\ServiceWaiver;
use App\Models\Team;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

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
            'logoUrl' => $settings->logoUrl(),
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

        DB::transaction(function () use ($request, $settings): void {
            $settings = BusinessSettings::query()->lockForUpdate()->findOrFail($settings->id);
            $attributes = $request->validated();
            unset($attributes['logo'], $attributes['remove_logo']);
            $settings->update($attributes);
            if ($request->hasFile('logo')) {
                $settings->addMediaFromRequest('logo')->toMediaCollection(BusinessSettings::LOGO_COLLECTION);
            } elseif ($request->boolean('remove_logo')) {
                $settings->clearMediaCollection(BusinessSettings::LOGO_COLLECTION);
            }
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Shop settings saved.')]);

        return to_route('shop.edit', ['current_team' => $current_team->slug]);
    }

    public function logo(Request $request, string $uuid): StreamedResponse
    {
        $media = Media::query()->where('uuid', $uuid)->where('collection_name', BusinessSettings::LOGO_COLLECTION)
            ->whereHasMorph('model', BusinessSettings::class, fn ($query) => $query->has('team'))->firstOrFail();

        return $media->toInlineResponse($request);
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
