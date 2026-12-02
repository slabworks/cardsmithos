<?php

namespace App\Http\Middleware;

use App\Models\Inquiry;
use App\Models\Todo;
use App\Support\PageMeta;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Middleware;
use Symfony\Component\HttpFoundation\Response;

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
     * Rotate the browser history key after a session or shop transition.
     *
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $sessionId = $request->session()->getId();
        $teamId = $request->user()?->current_team_id;
        if ($request->routeIs('login')) {
            Inertia::clearHistory();
        }
        $response = parent::handle($request, $next);

        if ($sessionId !== $request->session()->getId()
            || (! $request->isMethodSafe() && $teamId !== $request->user()?->current_team_id)) {
            Inertia::clearHistory();
        }

        return $response;
    }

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
            'inquiriesEnabled' => Inquiry::enabled(),
            'todosEnabled' => Todo::enabled(),
            'seo' => fn (): array => PageMeta::for($request)->toArray(),
            'csrfToken' => csrf_token(),
            'auth' => [
                'user' => fn () => $user?->only(['id', 'name', 'email', 'email_verified_at', 'created_at', 'updated_at']),
            ],
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
            'workspaceBrand' => function () use ($user): ?array {
                $team = $user?->currentTeam;
                if ($team === null) {
                    return null;
                }
                $settings = $team->businessSettings;

                return ['name' => $settings->company_name ?? $team->name, 'logoUrl' => $settings?->logoUrl()];
            },
            'currentTeam' => fn () => $user?->currentTeam ? $user->toUserTeam($user->currentTeam) : null,
            'teams' => fn () => $user?->toUserTeams(includeCurrent: true) ?? [],
        ];
    }
}
