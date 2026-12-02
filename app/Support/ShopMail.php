<?php

namespace App\Support;

use App\Models\Team;
use Illuminate\Notifications\Messages\MailMessage;

class ShopMail
{
    public static function message(Team $team, ?string $replyTo = null, ?string $replyName = null): MailMessage
    {
        $settings = $team->businessSettings;
        $name = $settings->company_name ?? $team->name;

        $message = (new MailMessage)
            ->from(config()->string('mail.from.address'), $name)
            ->salutation($name)
            ->markdown('mail.shop-notification', [
                'shopName' => $name,
                'logoUrl' => $settings?->logoUrl(),
            ]);
        $replyTo ??= $settings?->contact_email;
        if ($replyTo !== null) {
            $message->replyTo($replyTo, $replyName ?? $name);
        }

        return $message;
    }
}
