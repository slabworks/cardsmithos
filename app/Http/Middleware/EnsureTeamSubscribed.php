<?php

namespace App\Http\Middleware;

use App\Models\Team;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureTeamSubscribed
{
    /**
     * Lock the shop out of the app once its trial lapses without a subscription.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $team = $request->route('current_team');

        if ($team instanceof Team && ! $team->hasActiveAccess()) {
            return to_route('billing.show', ['current_team' => $team->slug]);
        }

        return $next($request);
    }
}
