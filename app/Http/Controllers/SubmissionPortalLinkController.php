<?php

namespace App\Http\Controllers;

use App\Models\Submission;
use App\Models\Team;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

class SubmissionPortalLinkController extends Controller
{
    /**
     * Issue a new portal link; the previous one stops working.
     */
    public function store(Team $current_team, Submission $submission): RedirectResponse
    {
        Gate::authorize('update', $submission);

        $submission->regeneratePortalToken();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('New portal link issued. The old link no longer works.')]);

        return back();
    }
}
