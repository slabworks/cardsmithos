<?php

namespace App\Notifications\Inquiries;

use App\Models\Inquiry;
use App\Models\User;
use App\Support\ShopMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class InquirySubmitted extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public Inquiry $inquiry)
    {
        $this->afterCommit();
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function shouldSend(object $notifiable, string $channel): bool
    {
        return Inquiry::enabled()
            && $notifiable instanceof User
            && $notifiable->ownedTeams()->whereKey($this->inquiry->team_id)->exists();
    }

    public function toMail(object $notifiable): MailMessage
    {
        $inquiry = $this->inquiry->loadMissing('team.businessSettings');
        $shopName = $inquiry->team->businessSettings->company_name ?? $inquiry->team->name;

        return ShopMail::message($inquiry->team)
            ->subject(__('New inquiry from :name', ['name' => $inquiry->name]))
            ->line(__(':name (:email) submitted an inquiry to :shop.', [
                'name' => $inquiry->name,
                'email' => $inquiry->email,
                'shop' => $shopName,
            ]))
            ->line(__('Cards to review: :count.', ['count' => count($inquiry->cards)]))
            ->line(__('Open the inquiry to review the card details and any damage photos.'))
            ->action(__('View inquiry'), route('inquiries.show', [$inquiry->team, $inquiry]));
    }
}
