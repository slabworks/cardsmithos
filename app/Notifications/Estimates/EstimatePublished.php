<?php

namespace App\Notifications\Estimates;

use App\Enums\EstimateStatus;
use App\Models\Estimate;
use App\Support\ShopMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class EstimatePublished extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public Estimate $estimate) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function shouldSend(AnonymousNotifiable $notifiable, string $channel): bool
    {
        $recipient = $notifiable->routeNotificationFor($channel);
        $estimate = Estimate::query()->whereHas('team')->find($this->estimate->id);

        if (! is_string($recipient) || $estimate === null || $estimate->status !== EstimateStatus::Sent
            || $estimate->isExpired() || strcasecmp($recipient, (string) $estimate->customer_email) !== 0) {
            return false;
        }

        $this->estimate = $estimate;

        return true;
    }

    public function toMail(object $notifiable): MailMessage
    {
        $estimate = $this->estimate->loadMissing('team.businessSettings');
        $shop = $estimate->team;

        return ShopMail::message($shop)
            ->subject('Review your repair estimate — '.($shop->businessSettings->company_name ?? $shop->name))
            ->greeting('Hi '.$estimate->customer_name.',')
            ->line('Your estimate is ready. Review the fee for each card, then approve or decline it.')
            ->line('No payment is taken when you approve. This estimate is available until '.$estimate->expires_at?->toFormattedDateString().'.')
            ->action('Review estimate', $estimate->customerUrl());
    }
}
