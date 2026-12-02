<?php

namespace App\Http\Middleware;

use App\Models\Team;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ResolveShopFormNumbers
{
    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        $team = $request->route('current_team');
        if ($team instanceof Team && ! $request->isMethodSafe()) {
            foreach (['customer_id' => 'customers', 'submission_id' => 'submissions', 'service_waiver_id' => 'serviceWaivers'] as $field => $relation) {
                $number = $request->input($field);
                if ($number !== null) {
                    $id = (is_int($number) || (is_string($number) && ctype_digit($number)))
                        ? $team->{$relation}()->where('team_number', $number)->value('id') : null;
                    $request->merge([$field => $id ?? -1]);
                }
            }
        }

        return $next($request);
    }
}
