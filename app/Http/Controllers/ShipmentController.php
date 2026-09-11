<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreShipmentRequest;
use App\Http\Requests\UpdateShipmentRequest;
use App\Models\Shipment;
use App\Models\Submission;
use App\Models\Team;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

class ShipmentController extends Controller
{
    public function store(StoreShipmentRequest $request, Team $current_team, Submission $submission): RedirectResponse
    {
        Gate::authorize('update', $submission);

        $attributes = $request->validated();

        if ($request->hasNoAddress()) {
            $attributes = [...$attributes, ...$submission->customer->addressAttributes()];
        }

        $submission->shipments()->create($attributes);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Shipment recorded.')]);

        return back();
    }

    public function update(UpdateShipmentRequest $request, Team $current_team, Submission $submission, Shipment $shipment): RedirectResponse
    {
        Gate::authorize('update', $shipment);

        $shipment->update($request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Shipment updated.')]);

        return back();
    }

    public function destroy(Team $current_team, Submission $submission, Shipment $shipment): RedirectResponse
    {
        Gate::authorize('delete', $shipment);

        $shipment->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Shipment removed.')]);

        return back();
    }
}
