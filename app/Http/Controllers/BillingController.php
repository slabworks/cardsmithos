<?php

namespace App\Http\Controllers;

use App\Models\Team;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class BillingController extends Controller
{
    /**
     * Show the shop's trial / subscription state.
     */
    public function show(Request $request, Team $current_team): Response
    {
        $subscription = $current_team->subscription();

        return Inertia::render('billing/show', [
            'team' => [
                'name' => $current_team->name,
                'slug' => $current_team->slug,
            ],
            'billing' => [
                'hasAccess' => $current_team->hasActiveAccess(),
                'onTrial' => $current_team->onGenericTrial(),
                'trialEndsAt' => $current_team->trial_ends_at?->toISOString(),
                'subscribed' => $current_team->subscribed(),
                'status' => $subscription?->stripe_status,
                'onGracePeriod' => $subscription?->onGracePeriod() ?? false,
                'endsAt' => $subscription?->ends_at?->toISOString(),
                'cardBrand' => $current_team->pm_type,
                'cardLastFour' => $current_team->pm_last_four,
            ],
            'canManageBilling' => $request->user()->can('manageBilling', $current_team),
            'checkoutStatus' => $request->query('checkout'),
        ]);
    }

    /**
     * Send the owner to Stripe Checkout for the CardsmithOS subscription.
     */
    public function checkout(Team $current_team): SymfonyResponse
    {
        Gate::authorize('manageBilling', $current_team);

        $checkout = $current_team
            ->newSubscription('default', config('cardsmithos.billing.price_id'))
            ->allowPromotionCodes()
            ->checkout([
                'success_url' => route('billing.show', ['current_team' => $current_team->slug, 'checkout' => 'success']),
                'cancel_url' => route('billing.show', ['current_team' => $current_team->slug, 'checkout' => 'cancelled']),
            ]);

        return Inertia::location($checkout->asStripeCheckoutSession()->url);
    }

    /**
     * Send the owner to the Stripe Customer Portal.
     */
    public function portal(Team $current_team): SymfonyResponse
    {
        Gate::authorize('manageBilling', $current_team);

        return Inertia::location(
            $current_team->billingPortalUrl(route('billing.show', ['current_team' => $current_team->slug])),
        );
    }
}
