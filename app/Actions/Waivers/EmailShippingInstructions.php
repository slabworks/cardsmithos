<?php

namespace App\Actions\Waivers;

use App\Models\ServiceWaiver;
use App\Notifications\Waivers\ShippingInstructions;
use App\Notifications\Waivers\ShippingInstructionsSent;
use Illuminate\Support\Facades\Notification;

class EmailShippingInstructions
{
    /**
     * Email the signer the shop's mailing address and a printable package slip.
     */
    public function handle(ServiceWaiver $waiver): bool
    {
        $waiver->loadMissing('team.businessSettings');

        if (! $waiver->isSigned() || blank($waiver->signer_email)) {
            return false;
        }

        $mailingAddress = trim((string) $waiver->team->businessSettings?->mailing_address);
        if ($mailingAddress === '') {
            return false;
        }

        $waiver->ensurePackageCode();

        Notification::route('mail', $waiver->signer_email)
            ->notify(new ShippingInstructions($waiver, $mailingAddress));

        $waiver->update([
            'shipping_instructions_sent_at' => now(),
        ]);

        $waiver->team->owner()?->notify(new ShippingInstructionsSent($waiver, $mailingAddress));

        return true;
    }
}
