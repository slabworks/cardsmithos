<?php

namespace App\Console\Commands;

use App\Models\Todo;
use App\Notifications\Todos\TodoReminder;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

#[Signature('todos:send-reminders')]
#[Description('Email to-do reminders that are due')]
class SendTodoReminders extends Command
{
    /**
     * Email open to-dos whose reminder day has arrived.
     */
    public function handle(): int
    {
        if (! Todo::enabled()) {
            $this->info('To-do reminders are paused.');

            return self::SUCCESS;
        }

        Todo::query()
            ->whereNull('completed_at')
            ->whereNull('reminder_sent_at')
            ->whereNotNull('remind_on')
            ->whereDate('remind_on', '<=', now()->toDateString())
            ->lazyById(100)
            ->each(function (Todo $todo): void {
                $recipient = $todo->reminderRecipient();

                if ($recipient === null) {
                    return;
                }

                DB::transaction(function () use ($todo, $recipient): void {
                    $todo->reminder_sent_at = Carbon::now();
                    $todo->save();

                    $recipient->notify((new TodoReminder($todo))->afterCommit());
                });
            });

        return self::SUCCESS;
    }
}
