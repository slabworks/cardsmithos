<?php

namespace App\Notifications\Waivers;

use App\Models\ServiceWaiver;
use App\Models\User;
use App\Support\ShopMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class WaiverSigned extends Notification implements ShouldQueue
{
    use IncludesCardRoster;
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

    public function shouldSend(object $notifiable, string $channel): bool
    {
        return $notifiable instanceof User
            && $notifiable->ownedTeams()->whereKey($this->waiver->team_id)->exists();
    }

    /**
     * Get the mail representation of the notification.
     */
    public function toMail(object $notifiable): MailMessage
    {
        $waiver = $this->waiver->load([
            'team.businessSettings',
            'customer' => fn ($query) => $query->where('team_id', $this->waiver->team_id),
        ]);
        $settings = $waiver->team->businessSettings;
        $shopName = $settings->company_name ?? $waiver->team->name;
        $signedAt = $waiver->signed_at?->timezone(config()->string('app.timezone'))->toDayDateTimeString();

        $message = ShopMail::message($waiver->team)
            ->subject(__(':signer signed their waiver', ['signer' => $waiver->signer_name]))
            ->line(__(':signer (:email) signed a service waiver for :shop.', [
                'signer' => $waiver->signer_name,
                'email' => $waiver->signer_email,
                'shop' => $shopName,
            ]))
            ->line(__('Signed :when.', ['when' => $signedAt]));

        if ($waiver->shipping_instructions_sent_at === null
            && ($settings->sends_shipping_instructions_on_sign ?? true)
            && blank($settings?->mailing_address)) {
            $message->line(__('The shipping instructions are waiting for your shop’s mailing address. Add it in Shop profile, then open this waiver and choose “Email shipping instructions”.'));
        }

        if ($waiver->customer) {
            $customer = $waiver->customer->email
                ? __(':name (:email)', ['name' => $waiver->customer->name, 'email' => $waiver->customer->email])
                : $waiver->customer->name;

            $message->line(__('Assigned customer: :customer.', ['customer' => $customer]));
        } else {
            $message->line(__('This waiver is not assigned to a customer yet.'));
        }

        $this->appendCardRoster($message, $waiver, __('Cards the customer added'));

        return $message->action(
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
