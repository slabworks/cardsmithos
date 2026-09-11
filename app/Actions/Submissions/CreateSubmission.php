<?php

namespace App\Actions\Submissions;

use App\Enums\SubmissionStatus;
use App\Models\Submission;
use App\Models\Team;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class CreateSubmission
{
    public function __construct(private IssueServiceWaiver $issueServiceWaiver) {}

    /**
     * Create a pending submission together with its unsigned waiver.
     */
    public function handle(Team $team, User $user, int $customerId, ?string $notes): Submission
    {
        return DB::transaction(function () use ($team, $user, $customerId, $notes) {
            $submission = $team->submissions()->create([
                'user_id' => $user->id,
                'customer_id' => $customerId,
                'status' => SubmissionStatus::Pending,
                'notes' => $notes,
            ]);

            $this->issueServiceWaiver->handle($submission);

            return $submission;
        });
    }
}
