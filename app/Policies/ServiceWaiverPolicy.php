<?php

namespace App\Policies;

use App\Models\ServiceWaiver;
use App\Models\User;

class ServiceWaiverPolicy
{
    public function update(User $user, ServiceWaiver $serviceWaiver): bool
    {
        return $user->belongsToTeam($serviceWaiver->team);
    }
}
