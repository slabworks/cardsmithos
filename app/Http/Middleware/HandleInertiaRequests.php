<?php

namespace App\Http\Middleware;

use App\Support\PageMeta;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'discordInviteUrl' => config('cardsmithos.discord_invite_url'),
            'seo' => fn (): array => PageMeta::for($request)->toArray(),
            'csrfToken' => csrf_token(),
            'auth' => [
                'user' => $user,
            ],
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
            'currentTeam' => fn () => $user?->currentTeam ? $user->toUserTeam($user->currentTeam) : null,
            'teams' => fn () => $user?->toUserTeams(includeCurrent: true) ?? [],
            'billing' => fn () => $user?->currentTeam ? [
                'hasAccess' => $user->currentTeam->hasActiveAccess(),
                'onTrial' => $user->currentTeam->onGenericTrial(),
                'trialEndsAt' => $user->currentTeam->trial_ends_at?->toISOString(),
                'subscribed' => $user->currentTeam->subscribed(),
            ] : null,
        ];
    }
}
