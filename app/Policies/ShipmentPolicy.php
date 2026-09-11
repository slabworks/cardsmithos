<?php

namespace App\Policies;

use App\Models\Shipment;
use App\Models\User;

class ShipmentPolicy
{
    public function update(User $user, Shipment $shipment): bool
    {
        return $user->belongsToTeam($shipment->submission->team);
    }

    public function delete(User $user, Shipment $shipment): bool
    {
        return $user->belongsToTeam($shipment->submission->team);
    }
}
