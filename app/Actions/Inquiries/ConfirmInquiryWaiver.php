<?php

namespace App\Actions\Inquiries;

use App\Actions\Waivers\AssignServiceWaiver;
use App\Actions\Waivers\CreateCustomerFromWaiver;
use App\Enums\CustomerPlatform;
use App\Models\Inquiry;
use App\Models\Team;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ConfirmInquiryWaiver
{
    public function __construct(
        private CreateCustomerFromWaiver $createCustomer,
        private AssignServiceWaiver $assignWaiver,
    ) {}

    public function handle(Inquiry $inquiry, int $waiverId, ?int $customerId, User $user): void
    {
        DB::transaction(function () use ($inquiry, $waiverId, $customerId, $user): void {
            $team = Team::query()->lockForUpdate()->findOrFail($inquiry->team_id);
            $inquiry = $team->inquiries()->lockForUpdate()->findOrFail($inquiry->id);
            if ($inquiry->confirmed_at !== null) {
                throw ValidationException::withMessages(['service_waiver_id' => 'This inquiry has already been linked.']);
            }

            $waiver = $team->serviceWaivers()->lockForUpdate()->findOrFail($waiverId);
            if (! $waiver->isSigned() || mb_strtolower(trim($waiver->signer_email ?? '')) !== $inquiry->email) {
                throw ValidationException::withMessages(['service_waiver_id' => 'Choose a signed waiver with the same email as this inquiry.']);
            }

            if ($waiver->customer_id !== null) {
                $customer = $team->customers()->findOrFail($waiver->customer_id);
                if ($customerId !== null && $customerId !== $customer->id) {
                    throw ValidationException::withMessages(['customer_id' => 'This waiver is already assigned to a different customer.']);
                }
            } else {
                $matches = $team->customers()->whereRaw('LOWER(TRIM(email)) = ?', [$inquiry->email]);
                if ($customerId !== null) {
                    $customer = $matches->findOrFail($customerId);
                    $this->assignWaiver->handle($waiver, $customer);
                } elseif ($matches->exists()) {
                    throw ValidationException::withMessages(['customer_id' => 'Select the existing customer with this email before confirming.']);
                } else {
                    $customer = $this->createCustomer->handle($waiver, $user);
                    if (filled($inquiry->instagram_handle)) {
                        $customer->update([
                            'platform' => CustomerPlatform::Instagram,
                            'handle' => ltrim($inquiry->instagram_handle, '@'),
                        ]);
                    }
                }
            }

            $inquiry->service_waiver_id = $waiver->id;
            $inquiry->customer_id = $customer->id;
            $inquiry->confirmed_by = $user->id;
            $inquiry->confirmed_at = now();
            $inquiry->save();
        });
    }
}
