<?php

namespace App\Notifications\Waivers;

use App\Models\Estimate;
use App\Models\ServiceWaiver;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Queue\Attributes\DeleteWhenMissingModels;
use Illuminate\Support\Facades\Config;

#[DeleteWhenMissingModels]
class WaiverSigningLink extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public Estimate $estimate, public ServiceWaiver $waiver) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function shouldSend(AnonymousNotifiable $notifiable, string $channel): bool
    {
        $estimate = Estimate::query()->whereHas('team')->with('team.businessSettings')->find($this->estimate->id);
        $recipient = $notifiable->routeNotificationFor($channel);
        if ($estimate === null || ! is_string($recipient) || strcasecmp(trim($recipient), trim((string) $estimate->customer_email)) !== 0) {
            return false;
        }

        $waiver = $estimate->intakeWaiverForEmail();
        if ($waiver === null || ! $waiver->is($this->waiver)) {
            return false;
        }

        $this->estimate = $estimate;
        $this->waiver = $waiver;

        return true;
    }

    public function toMail(object $notifiable): MailMessage
    {
        $shop = $this->estimate->team->loadMissing('businessSettings');
        $shopName = $shop->businessSettings->company_name ?? $shop->name;
        $from = Config::string('mail.from.address');
        $replyTo = $shop->businessSettings->contact_email ?? $shop->owner()->email ?? $from;

        return (new MailMessage)
            ->from($from, $shopName)
            ->replyTo($replyTo, $shopName)
            ->subject('Please sign your service waiver for '.$shopName)
            ->greeting('Hi '.($this->estimate->signer_name ?: $this->estimate->customer_name).',')
            ->line('You approved repairs on estimate #'.$this->estimate->id.'. Please review and sign the service waiver so '.$shopName.' can start your submission.')
            ->action('Sign service waiver', $this->waiver->signedUrlFor('waiver.show'))
            ->line('This link expires on '.$this->waiver->expires_at->toFormattedDateString().'.')
            ->salutation($shopName);
    }
}
