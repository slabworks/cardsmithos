<?php

namespace App\Actions\Waivers;

use App\Models\Customer;
use App\Models\Inquiry;
use App\Models\ServiceWaiver;
use App\Models\Team;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use LogicException;

class CreateCustomerFromWaiver
{
    public function __construct(private AssignServiceWaiver $assignServiceWaiver) {}

    /**
     * Create a shop customer from the signature and assign this waiver to them.
     *
     * @throws LogicException When the waiver is already assigned or has no signer name.
     */
    public function handle(ServiceWaiver $waiver, User $creator): Customer
    {
        return DB::transaction(function () use ($waiver, $creator): Customer {
            $contact = Inquiry::enabled() ? null : $waiver->pendingInquiryEmail();
            if ($contact !== null) {
                Team::query()->lockForUpdate()->findOrFail($waiver->team_id);
            }
            $locked = ServiceWaiver::query()->lockForUpdate()->findOrFail($waiver->id);

            if ($locked->customer_id !== null) {
                throw new LogicException('This waiver is already assigned to a customer.');
            }

            if (blank($locked->signer_name)) {
                throw new LogicException('This waiver has no signer name to create a customer from.');
            }

            if ($contact !== null && Customer::query()->where('team_id', $locked->team_id)->matchingEmail($contact)
                ->lockForUpdate()->first(['id']) !== null) {
                throw new LogicException('Assign the existing customer with this email address.');
            }

            $customer = Customer::query()->create([
                'team_id' => $locked->team_id,
                'user_id' => $creator->id,
                'name' => $locked->signer_name,
                'email' => $locked->signer_email,
            ]);

            $this->assignServiceWaiver->handle($locked, $customer);

            return $customer;
        });
    }
}
