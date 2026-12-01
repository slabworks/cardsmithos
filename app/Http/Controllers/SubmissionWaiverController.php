<?php

namespace App\Http\Controllers;

use App\Actions\Waivers\IssueServiceWaiver;
use App\Models\ServiceWaiver;
use App\Models\Submission;
use App\Models\Team;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class SubmissionWaiverController extends Controller
{
    public function store(Team $current_team, Submission $submission, IssueServiceWaiver $issue): RedirectResponse
    {
        Gate::authorize('update', $submission);
        Gate::authorize('create', ServiceWaiver::class);

        DB::transaction(function () use ($current_team, $submission, $issue): void {
            $submission = $current_team->submissions()->lockForUpdate()->findOrFail($submission->id);
            $customer = $current_team->customers()->lockForUpdate()->findOrFail($submission->customer_id);

            if (! $customer->serviceWaivers()->whereBelongsTo($current_team)->exists()) {
                $issue->handle($current_team, $customer);
            }
        }, attempts: 3);

        return to_route('submissions.show', [$current_team, $submission]);
    }
}
