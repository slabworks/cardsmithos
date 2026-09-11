<?php

namespace App\Http\Controllers;

use App\Actions\Submissions\IssueServiceWaiver;
use App\Models\Submission;
use App\Models\Team;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

class ServiceWaiverController extends Controller
{
    /**
     * Issue a fresh signing window for an unsigned waiver.
     */
    public function renew(Team $current_team, Submission $submission, IssueServiceWaiver $issueServiceWaiver): RedirectResponse
    {
        Gate::authorize('update', $submission);

        if ($submission->hasSignedWaiver()) {
            Inertia::flash('toast', ['type' => 'error', 'message' => __('This waiver has already been signed.')]);

            return back();
        }

        $issueServiceWaiver->handle($submission);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Waiver link renewed.')]);

        return back();
    }
}
