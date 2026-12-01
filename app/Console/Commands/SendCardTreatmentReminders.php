<?php

namespace App\Console\Commands;

use App\Jobs\SendCardTreatmentReminder;
use App\Models\CardTreatment;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('cards:send-treatment-reminders')]
#[Description('Queue email reminders for card treatments whose timers are due')]
class SendCardTreatmentReminders extends Command
{
    public function handle(): int
    {
        CardTreatment::query()
            ->whereNull('ended_at')
            ->whereNull('reminder_sent_at')
            ->whereNotNull('remind_at')
            ->where('remind_at', '<=', now())
            ->lazyById(100)
            ->each(function (CardTreatment $treatment): void {
                $remindAt = $treatment->remind_at?->toISOString();

                if ($remindAt !== null) {
                    SendCardTreatmentReminder::dispatch($treatment->id, $remindAt);
                }
            });

        return self::SUCCESS;
    }
}
