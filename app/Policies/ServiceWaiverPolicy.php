<?php

namespace App\Policies;

use App\Models\ServiceWaiver;
use App\Models\User;

class ServiceWaiverPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, ServiceWaiver $serviceWaiver): bool
    {
        return $user->belongsToTeam($serviceWaiver->team);
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, ServiceWaiver $serviceWaiver): bool
    {
        return $user->belongsToTeam($serviceWaiver->team);
    }

    public function delete(User $user, ServiceWaiver $serviceWaiver): bool
    {
        return $user->belongsToTeam($serviceWaiver->team) && ! $serviceWaiver->isSigned();
    }
}
