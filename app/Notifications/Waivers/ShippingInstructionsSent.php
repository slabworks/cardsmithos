<?php

namespace App\Notifications\Waivers;

use App\Models\ServiceWaiver;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ShippingInstructionsSent extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * Create a new notification instance.
     */
    public function __construct(public ServiceWaiver $waiver)
    {
        //
    }

    /**
     * Get the notification's delivery channels.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    /**
     * Get the mail representation of the notification.
     */
    public function toMail(object $notifiable): MailMessage
    {
        $waiver = $this->waiver->loadMissing('team');

        return (new MailMessage)
            ->subject(__(':signer has received their shipping instructions', [
                'signer' => $waiver->signer_name,
            ]))
            ->line(__(':signer (:email) was emailed shipping instructions and a printable package slip.', [
                'signer' => $waiver->signer_name,
                'email' => $waiver->signer_email,
            ]))
            ->action(
                __('View waiver'),
                route('waivers.show', [
                    'current_team' => $waiver->team,
                    'serviceWaiver' => $waiver,
                ]),
            );
    }

    /**
     * Get the array representation of the notification.
     *
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'waiver_id' => $this->waiver->id,
            'signer_name' => $this->waiver->signer_name,
            'signer_email' => $this->waiver->signer_email,
        ];
    }
}
