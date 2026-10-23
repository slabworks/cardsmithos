<?php

namespace App\Notifications\Waivers;

use App\Enums\Tcg;
use App\Models\ServiceWaiver;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\HtmlString;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\Part\DataPart;

class ShippingInstructions extends Notification implements ShouldQueue
{
    use Queueable;

    public const GUIDE_URL = 'https://slabworks.ca/how-to-ship-trading-cards';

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
        $waiver = $this->waiver->loadMissing('team.businessSettings');
        $shopName = $waiver->team->businessSettings->company_name ?? $waiver->team->name;
        $address = trim((string) $waiver->team->businessSettings->mailing_address);
        $code = $waiver->packageCodeLabel();
        $qr = (new DataPart($waiver->packageQrPng(), 'package-qr.png', 'image/png'))
            ->asInline()
            ->setContentId('package-qr@cardsmithos');

        $message = (new MailMessage)
            ->subject(__('Ship your cards to :shop', ['shop' => $shopName]))
            ->greeting(__('Hi :name,', ['name' => $waiver->signer_name]))
            ->line(__('Thanks for signing the service waiver with :shop. Please ship the cards you agreed to send to:', [
                'shop' => $shopName,
            ]));

        $addressHtml = collect(preg_split('/\R/', $address) ?: [])
            ->map(fn (string $line): string => trim($line))
            ->filter()
            ->map(fn (string $line): string => e($line))
            ->implode('<br>');

        $message->line(new HtmlString(
            '<table class="panel" width="100%" cellpadding="0" cellspacing="0" role="presentation">'
            .'<tr><td class="panel-content"><table width="100%" cellpadding="0" cellspacing="0" role="presentation">'
            .'<tr><td class="panel-item">'.$addressHtml.'</td></tr>'
            .'</table></td></tr></table>'
        ));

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

        if ($waiver->card_roster !== null && $waiver->card_roster !== []) {
            $message->line(new HtmlString('<h2>'.e(__('Cards in this package')).'</h2>'));

            foreach ($waiver->card_roster as $index => $card) {
                $details = array_filter([
                    Tcg::tryFrom($card['tcg'])?->label() ?? $card['tcg'],
                    $card['set_name'] ?? null,
                    $card['collector_number'] ?? null,
                ]);

                $cardHtml = '<p style="page-break-inside:avoid"><strong>'
                    .e(($index + 1).'. '.$card['name']).'</strong><br>'
                    .e(implode(' · ', $details));

                if (filled($card['notes'] ?? null)) {
                    $cardHtml .= '<br><strong>'.e(__('Condition notes:')).'</strong> '
                        .nl2br(e($card['notes']));
                }

                $message->line(new HtmlString($cardHtml.'</p>'));
            }
        }

        $message
            ->action(__('How to ship trading cards'), self::GUIDE_URL)
            ->withSymfonyMessage(function (Email $email) use ($qr): void {
                $email->addPart($qr);
            });

        $contactEmail = $waiver->team->businessSettings->contact_email;

        if (filled($contactEmail)) {
            $message->line(__('If you need help, contact us at :email.', ['email' => $contactEmail]));
        }

        $message->line(__('Please do not reply to this email. Replies are not monitored.'));

        return $message;
    }
}
