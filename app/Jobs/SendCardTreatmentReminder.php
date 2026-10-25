<?php

namespace App\Jobs;

use App\Enums\CardStatus;
use App\Enums\SubmissionStatus;
use App\Models\CardTreatment;
use App\Notifications\Cards\TreatmentReminder;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

class SendCardTreatmentReminder implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $uniqueFor = 300;

    public int $tries = 3;

    public int $backoff = 60;

    public function __construct(public int $treatmentId, public string $remindAt) {}

    public function uniqueId(): string
    {
        return $this->treatmentId.':'.$this->remindAt;
    }

    public function handle(): void
    {
        DB::transaction(function (): void {
            $treatment = CardTreatment::query()->lockForUpdate()->find($this->treatmentId);

            if ($treatment === null || $treatment->ended_at !== null
                || $treatment->reminder_sent_at !== null || $treatment->remind_at === null
                || $treatment->remind_at->toISOString() !== $this->remindAt
                || $treatment->remind_at->isFuture()) {
                return;
            }

            $treatment->load(['creator', 'card.submission.team']);
            $recipient = $treatment->creator;
            $submission = $treatment->card->submission;

            if ($recipient === null || ! $recipient->belongsToTeam($submission->team)
                || $treatment->card->status !== CardStatus::InProgress
                || ! in_array($submission->status, [SubmissionStatus::Pending, SubmissionStatus::InProgress], true)) {
                return;
            }

            $recipient->notify(new TreatmentReminder($treatment));
            $treatment->update(['reminder_sent_at' => now()]);
        });
    }
}
