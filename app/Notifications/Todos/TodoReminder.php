<?php

namespace App\Notifications\Todos;

use App\Models\Todo;
use App\Models\User;
use App\Support\ShopMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

class TodoReminder extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public Todo $todo) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        $this->todo->refresh();

        if ($this->todo->completed_at !== null || $this->todo->remind_on === null) {
            return [];
        }

        return ['mail'];
    }

    public function shouldSend(object $notifiable, string $channel): bool
    {
        return Todo::enabled()
            && $notifiable instanceof User
            && $this->todo->reminderRecipient()?->is($notifiable) === true;
    }

    public function toMail(object $notifiable): MailMessage
    {
        $todo = $this->todo->loadMissing('team');
        $shopName = $todo->team->name;

        $message = ShopMail::message($todo->team)
            ->subject(__('Reminder: :task', ['task' => Str::limit($todo->body, 80)]))
            ->greeting(__('Hi :name,', ['name' => $notifiable instanceof User ? $notifiable->name : __('there')]))
            ->line(__('This to-do is still open for :shop.', ['shop' => $shopName]))
            ->line($todo->body);

        if ($todo->due_on !== null) {
            $message->line(__('Due :date.', ['date' => $todo->due_on->toFormattedDateString()]));
        }

        $message
            ->action(__('Open to-dos'), route('todos.index', ['current_team' => $todo->team]))
            ->line(__('Please do not reply to this email.'));

        return $message;
    }
}
