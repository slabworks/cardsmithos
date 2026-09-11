<?php

namespace App\Actions\Submissions;

use App\Models\ServiceWaiver;
use App\Models\Submission;

class IssueServiceWaiver
{
    /**
     * Create the submission's waiver, or extend the signing window of an unsigned one.
     */
    public function handle(Submission $submission): ServiceWaiver
    {
        $expiresAt = now()->addDays(config('cardsmithos.waiver.expiration_days'));

        $waiver = $submission->waiver;

        if ($waiver === null) {
            return $submission->waiver()->create([
                'team_id' => $submission->team_id,
                'expires_at' => $expiresAt,
            ]);
        }

        if (! $waiver->isSigned()) {
            $waiver->update(['expires_at' => $expiresAt]);
        }

        return $waiver;
    }
}
