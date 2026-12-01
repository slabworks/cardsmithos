<?php

namespace App\Actions\Inquiries;

use App\Actions\Waivers\IssueServiceWaiver;
use App\Models\Inquiry;
use App\Models\ServiceWaiver;
use Illuminate\Support\Facades\DB;

class PrepareInquiryWaiver
{
    public function __construct(private IssueServiceWaiver $issue) {}

    public function handle(Inquiry $inquiry): ?ServiceWaiver
    {
        return DB::transaction(function () use ($inquiry): ?ServiceWaiver {
            $inquiry = Inquiry::query()->lockForUpdate()->findOrFail($inquiry->id);
            if ($inquiry->confirmed_at !== null) {
                return null;
            }
            if ($inquiry->service_waiver_id !== null) {
                return $inquiry->waiver()->where('team_id', $inquiry->team_id)->whereNull('customer_id')->first();
            }
            if ($inquiry->matchingSignedWaivers()->exists()) {
                return null;
            }

            $waiver = $this->issue->handle($inquiry->team);
            $inquiry->waiver()->associate($waiver);
            $inquiry->save();

            return $waiver;
        });
    }
}
