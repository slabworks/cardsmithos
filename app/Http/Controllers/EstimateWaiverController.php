<?php

namespace App\Http\Controllers;

use App\Actions\Waivers\IssueServiceWaiver;
use App\Enums\EstimateDecision;
use App\Enums\EstimateStatus;
use App\Models\Customer;
use App\Models\Estimate;
use App\Models\ServiceWaiver;
use App\Models\Team;
use App\Notifications\Waivers\WaiverSigningLink;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class EstimateWaiverController extends Controller
{
    public function store(Request $request, Team $current_team, Estimate $estimate, IssueServiceWaiver $issue): RedirectResponse
    {
        Gate::authorize('update', $estimate);
        Gate::authorize('create', ServiceWaiver::class);

        $request->validate(['customer_id' => ['nullable', 'integer']]);
        DB::transaction(function () use ($request, $current_team, $estimate, $issue): void {
            $team = Team::query()->lockForUpdate()->findOrFail($current_team->id);
            $estimate = $team->estimates()->lockForUpdate()->findOrFail($estimate->id);

            if ($estimate->inquiry_id !== null || $estimate->status !== EstimateStatus::Responded
                || ! $estimate->items()->where('decision', EstimateDecision::Approved)->exists()) {
                throw ValidationException::withMessages(['estimate' => 'A customer must approve a repair on this direct estimate before you prepare a waiver.']);
            }

            if ($estimate->service_waiver_id !== null) {
                return;
            }

            $email = $estimate->customer_email;
            if ($email === null || trim($email) === '') {
                throw ValidationException::withMessages(['estimate' => 'A contact email is needed to prepare the signing link.']);
            }

            if ($estimate->matchingIntakeWaivers()->exists()) {
                throw ValidationException::withMessages(['estimate' => 'A signed waiver is already available. Use it to start this submission.']);
            }

            $matches = $team->customers()->matchingEmail($email);
            if ($request->filled('customer_id')) {
                $customer = $matches->whereKey($request->integer('customer_id'))->first();
                if ($customer === null) {
                    throw ValidationException::withMessages(['customer_id' => 'Choose a customer from this shop with the email address on the estimate.']);
                }
            } else {
                $customers = $matches->limit(2)->get();
                if ($customers->count() > 1) {
                    throw ValidationException::withMessages(['customer_id' => 'Choose which customer this estimate is for.']);
                }

                $customer = $customers->first();
                if ($customer === null) {
                    Gate::authorize('create', Customer::class);
                    $customer = $team->customers()->create([
                        'user_id' => $this->authenticatedUser($request)->id,
                        'name' => filled($estimate->signer_name) ? $estimate->signer_name : $estimate->customer_name,
                        'email' => $email,
                    ]);
                }
            }

            $estimate->waiver()->associate($issue->handle($team, $customer));
            $estimate->save();
        }, attempts: 3);

        return to_route('estimates.show', [$current_team, $estimate]);
    }

    public function send(Team $current_team, Estimate $estimate): RedirectResponse
    {
        Gate::authorize('update', $estimate);

        $waiver = $estimate->intakeWaiverForEmail();
        if ($waiver === null) {
            throw ValidationException::withMessages(['estimate' => 'Check that the approved estimate has an active, unsigned waiver for this customer’s email address.']);
        }

        Gate::authorize('update', $waiver);
        Notification::route('mail', $estimate->customer_email)->notify(new WaiverSigningLink($estimate, $waiver));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Waiver link queued for :email.', ['email' => $estimate->customer_email])]);

        return to_route('estimates.show', [$current_team, $estimate]);
    }
}
