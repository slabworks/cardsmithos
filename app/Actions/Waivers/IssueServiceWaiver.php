<?php

namespace App\Actions\Waivers;

use App\Models\Customer;
use App\Models\ServiceWaiver;
use App\Models\Team;
use LogicException;

class IssueServiceWaiver
{
    /**
     * Create a standalone unsigned waiver, optionally already assigned to a customer.
     */
    public function handle(Team $team, ?Customer $customer = null): ServiceWaiver
    {
        if ($customer !== null && $customer->team_id !== $team->id) {
            throw new LogicException('The waiver and customer must belong to the same shop.');
        }

        return $team->serviceWaivers()->create([
            'customer_id' => $customer?->id,
            'agreement_text' => $team->businessSettings()->value('waiver_agreement_text') ?? ServiceWaiver::standardAgreementText(),
            'expires_at' => now()->addDays(config()->integer('cardsmithos.waiver.expiration_days')),
        ]);
    }
}
