<?php

namespace App\Actions\Waivers;

use App\Models\Customer;
use App\Models\ServiceWaiver;
use LogicException;

class AssignServiceWaiver
{
    /**
     * Attach an unassigned waiver to a customer. Already-assigned waivers stay put.
     */
    public function handle(ServiceWaiver $waiver, Customer $customer): ServiceWaiver
    {
        if ($waiver->customer_id !== null) {
            throw new LogicException('This waiver is already assigned to a customer.');
        }

        $waiver->update(['customer_id' => $customer->id]);

        return $waiver;
    }
}
