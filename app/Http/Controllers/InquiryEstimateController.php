<?php

namespace App\Http\Controllers;

use App\Actions\Inquiries\CreateEstimateFromInquiry;
use App\Models\Estimate;
use App\Models\Inquiry;
use App\Models\Team;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class InquiryEstimateController extends Controller
{
    public function store(Request $request, Team $current_team, Inquiry $inquiry, CreateEstimateFromInquiry $create): RedirectResponse
    {
        Gate::authorize('view', $inquiry);
        Gate::authorize('create', Estimate::class);
        $estimate = $create->handle($inquiry, $this->authenticatedUser($request));

        return to_route('estimates.show', [$current_team, $estimate]);
    }
}
