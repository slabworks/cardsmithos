<?php

namespace App\Http\Middleware;

use App\Enums\TeamRole;
use App\Models\Team;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

class EnsureTeamMembership
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next, ?string $minimumRole = null): Response
    {
        $user = $request->user();
        $route = $request->route();
        abort_if(! $user || ! $route, 403);

        $parameter = $route->hasParameter('current_team') ? 'current_team' : 'team';
        $team = $user->teams()->where('teams.slug', $route->parameter($parameter))->first();
        abort_if($team === null, 403);

        $this->ensureTeamMemberHasRequiredRole($user, $team, $minimumRole);

        $route->setParameter($parameter, $team);

        if ($parameter === 'current_team' && ! $user->isCurrentTeam($team)) {
            abort_unless($user->switchTeam($team), 403);
            Inertia::clearHistory();
        }

        return $next($request);
    }

    /**
     * Ensure the given user has at least the given role, if applicable.
     */
    protected function ensureTeamMemberHasRequiredRole(User $user, Team $team, ?string $minimumRole): void
    {
        if ($minimumRole === null) {
            return;
        }

        $role = $user->teamRole($team);

        $requiredRole = TeamRole::tryFrom($minimumRole);

        abort_if(
            $requiredRole === null ||
            $role === null ||
            ! $role->isAtLeast($requiredRole),
            403,
        );
    }
}
