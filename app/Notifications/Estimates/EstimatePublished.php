<?php

namespace App\Notifications\Estimates;

use App\Enums\EstimateStatus;
use App\Models\Estimate;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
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

    public function shouldSend(object $notifiable, string $channel): bool
    {
        $estimate = $this->estimate->fresh();

        return $estimate !== null
            && $estimate->status === EstimateStatus::Sent
            && ! $estimate->isExpired();
    }

    public function toMail(object $notifiable): MailMessage
    {
        $estimate = $this->estimate->fresh(['team.businessSettings']) ?? $this->estimate;
        $shop = $estimate->team;

        return (new MailMessage)
            ->subject('Review your repair estimate — '.($shop->businessSettings->company_name ?? $shop->name))
            ->greeting('Hi '.$estimate->customer_name.',')
            ->line('Your estimate is ready. Review the fee for each card, then approve or decline it.')
            ->line('No payment is taken when you approve. This estimate is available until '.$estimate->expires_at?->toFormattedDateString().'.')
            ->action('Review estimate', $estimate->customerUrl());
    }
}
