<?php

namespace App\Notifications\Waivers;

use App\Models\ServiceWaiver;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\HtmlString;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\Part\DataPart;

class PackageSlip extends Notification implements ShouldQueue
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
        $waiver = $this->waiver->loadMissing('team.businessSettings');
        $shopName = $waiver->team->businessSettings->company_name ?? $waiver->team->name;
        $code = $waiver->packageCodeLabel();
        $qr = (new DataPart($waiver->packageQrPng(), 'package-qr.png', 'image/png'))
            ->asInline()
            ->setContentId('package-qr@cardsmithos');

        $message = (new MailMessage)
            ->subject(__('Print this slip for your package to :shop', ['shop' => $shopName]))
            ->greeting(__('Hi :name,', ['name' => $waiver->signer_name]))
            ->line(__('Print this email and put it inside the package, on top of the cards. :shop uses this code to match the package to your waiver.', [
                'shop' => $shopName,
            ]))
            ->line(new HtmlString(
                '<p style="text-align:center">'
                .'<img src="cid:package-qr@cardsmithos" alt="'.e(__('Package code :code', ['code' => $code])).'" width="180" height="180">'
                .'<br><strong style="font-size:20px;letter-spacing:2px">'.e($code).'</strong>'
                .'</p>'
            ))
            ->withSymfonyMessage(function (Email $email) use ($qr): void {
                $email->addPart($qr);
            })
            ->line(__('Please do not reply to this email. Replies are not monitored.'));

        $contactEmail = $waiver->team->businessSettings->contact_email;

        if (filled($contactEmail)) {
            $message->line(__('If you need help, contact us at :email.', ['email' => $contactEmail]));
        }

        return $message;
    }
}
