<?php

namespace App\Actions\Submissions;

use App\Enums\SubmissionStatus;
use App\Models\CatalogCard;
use App\Models\Submission;
use App\Models\Team;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class CreateSubmission
{
    /**
     * Create a pending intake record. Waivers are issued separately.
     */
    public function handle(Team $team, User $user, int $customerId, ?string $notes, ?int $waiverId = null): Submission
    {
        return DB::transaction(function () use ($team, $user, $customerId, $notes, $waiverId): Submission {
            $waiver = $waiverId === null ? null : $team->serviceWaivers()->where('customer_id', $customerId)
                ->whereNotNull('signed_at')->lockForUpdate()->findOrFail($waiverId);

            $submission = $team->submissions()->create([
                'service_waiver_id' => $waiver?->id,
                'user_id' => $user->id,
                'customer_id' => $customerId,
                'status' => SubmissionStatus::Pending,
                'notes' => $notes,
            ]);

            $roster = $waiver->card_roster ?? [];
            $catalogIds = CatalogCard::query()->whereIntegerInRaw('id', array_column($roster, 'catalog_card_id'))->pluck('id')->flip();
            foreach ($roster as $entry) {
                $catalogId = $entry['catalog_card_id'] ?? null;
                $submission->cards()->create([
                    'name' => $entry['name'],
                    'tcg' => $entry['tcg'],
                    'collector_number' => $entry['collector_number'] ?? null,
                    'catalog_card_id' => $catalogId !== null && $catalogIds->has($catalogId) ? $catalogId : null,
                ]);
            }

            return $submission;
        });
    }
}
