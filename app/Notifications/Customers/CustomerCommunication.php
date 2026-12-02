<?php

namespace App\Notifications\Customers;

use App\Models\Submission;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class CustomerCommunication extends Notification implements ShouldQueue
{
    use Queueable;

    /** @param list<string> $lines */
    public function __construct(
        public string $customerName,
        public string $type,
        public string $portalUrl,
        public string $senderName,
        public string $senderEmail,
        public array $lines,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function shouldSend(AnonymousNotifiable $notifiable, string $channel): bool
    {
        $email = $notifiable->routeNotificationFor($channel);
        $portalPath = parse_url($this->portalUrl, PHP_URL_PATH);
        if (! is_string($email) || ! is_string($portalPath)) {
            return false;
        }

        return Submission::query()
            ->where('portal_token', basename($portalPath))
            ->whereHas('team')
            ->whereHas('customer', fn (Builder $customers) => $customers
                ->whereColumn('customers.team_id', 'submissions.team_id')
                ->matchingEmail($email))
            ->exists();
    }

    public function toMail(object $notifiable): MailMessage
    {
        $subject = match ($this->type) {
            'received' => 'Package received — your cards are in the queue',
            'progress' => 'Progress on your cards',
            'finished' => 'Your cards are finished',
            'shipped' => 'Your package has been shipped',
            'invoice' => 'Your estimated invoice',
            default => throw new \InvalidArgumentException('Unsupported customer communication type.'),
        };
        $message = (new MailMessage)->subject($subject)
            ->greeting('Hi '.$this->customerName.',')
            ->replyTo($this->senderEmail, $this->senderName);

        foreach ($this->lines as $line) {
            $message->line($line);
        }

        return $message->action('View your customer portal', $this->portalUrl)
            ->salutation($this->senderName);
    }
}
