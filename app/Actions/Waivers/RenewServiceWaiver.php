<?php

namespace App\Actions\Waivers;

use App\Models\ServiceWaiver;

class RenewServiceWaiver
{
    /**
     * Extend the signing window of an unsigned waiver.
     */
    public function handle(ServiceWaiver $waiver): ServiceWaiver
    {
        if ($waiver->isSigned()) {
            return $waiver;
        }

        $waiver->update([
            'expires_at' => now()->addDays(config()->integer('cardsmithos.waiver.expiration_days')),
        ]);

        return $waiver;
    }
}
