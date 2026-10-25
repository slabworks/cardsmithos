<?php

namespace App\Policies;

use App\Enums\EstimateStatus;
use App\Models\Estimate;
use App\Models\User;

class EstimatePolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Estimate $estimate): bool
    {
        return $user->belongsToTeam($estimate->team);
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, Estimate $estimate): bool
    {
        return $user->belongsToTeam($estimate->team);
    }

    public function delete(User $user, Estimate $estimate): bool
    {
        return $user->belongsToTeam($estimate->team) && $estimate->status === EstimateStatus::Draft;
    }
}
