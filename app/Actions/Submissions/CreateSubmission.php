<?php

namespace App\Actions\Submissions;

use App\Enums\SubmissionStatus;
use App\Models\Submission;
use App\Models\Team;
use App\Models\User;

class CreateSubmission
{
    /**
     * Create a pending intake record. Waivers are issued separately.
     */
    public function handle(Team $team, User $user, int $customerId, ?string $notes): Submission
    {
        return $team->submissions()->create([
            'user_id' => $user->id,
            'customer_id' => $customerId,
            'status' => SubmissionStatus::Pending,
            'notes' => $notes,
        ]);
    }
}
