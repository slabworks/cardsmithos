<?php

namespace App\Notifications\Waivers;

use App\Models\ServiceWaiver;
use App\Support\ShopMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\HtmlString;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\Part\DataPart;

class ShippingInstructions extends Notification implements ShouldQueue
{
    use IncludesCardRoster;
    use IncludesShippingAddress;
    use Queueable;

    public const GUIDE_URL = 'https://slabworks.ca/how-to-ship-trading-cards';

    /**
     * Create a new notification instance.
     */
    public function __construct(public ServiceWaiver $waiver, private ?string $mailingAddress = null) {}

    /**
     * Get the notification's delivery channels.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function shouldSend(AnonymousNotifiable $notifiable, string $channel): bool
    {
        $recipient = $notifiable->routeNotificationFor($channel);
        $waiver = ServiceWaiver::query()->whereHas('team')->find($this->waiver->id);

        if (! is_string($recipient) || $waiver === null || ! $waiver->isSigned()
            || strcasecmp($recipient, (string) $waiver->signer_email) !== 0) {
            return false;
        }

        $this->waiver = $waiver;

        return true;
    }

    /**
     * Get the mail representation of the notification.
     */
    public function toMail(object $notifiable): MailMessage
    {
        $waiver = $this->waiver->loadMissing('team.businessSettings');
        $shopName = $waiver->team->businessSettings->company_name ?? $waiver->team->name;
        $address = $this->mailingAddress ?? (string) $waiver->team->businessSettings?->mailing_address;
        $code = $waiver->packageCodeLabel();
        $qr = (new DataPart($waiver->packageQrPng(), 'package-qr.png', 'image/png'))
            ->asInline()
            ->setContentId('package-qr@cardsmithos');

        $message = ShopMail::message($waiver->team)
            ->subject(__('Ship your cards to :shop', ['shop' => $shopName]))
            ->greeting(__('Hi :name,', ['name' => $waiver->signer_name]))
            ->line(__('Thanks for signing the service waiver with :shop. Please ship the cards you agreed to send to:', [
                'shop' => $shopName,
            ]))
            ->line($this->shippingAddressPanel($address));

        $message
            ->line(__('You choose the carrier, the service, and whether to add insurance. Shipping and insurance are supplied by you, at your discretion and your expense. :shop does not provide a label or coverage.', [
                'shop' => $shopName,
            ]))
            ->line(__('Print this email and put it inside the package, on top of the cards. :shop uses this code to match the package to you. A name on the box is not enough.', [
                'shop' => $shopName,
            ]))
            ->line(new HtmlString(
                '<p style="text-align:center">'
                .'<img src="cid:package-qr@cardsmithos" alt="'.e(__('Package code :code', ['code' => $code])).'" width="180" height="180">'
                .'<br><strong style="font-size:20px;letter-spacing:2px">'.e($code).'</strong>'
                .'</p>'
            ));

        $this->appendCardRoster($message, $waiver, __('Cards in this package'));

        $message
            ->action(__('How to ship trading cards'), self::GUIDE_URL)
            ->withSymfonyMessage(function (Email $email) use ($qr): void {
                $email->addPart($qr);
            });

        $contactEmail = $waiver->team->businessSettings?->contact_email;

        if (filled($contactEmail)) {
            $message->line(__('If you need help, contact us at :email.', ['email' => $contactEmail]));
        }

        $message->line(__('Please do not reply to this email. Replies are not monitored.'));

        return $message;
    }
}
