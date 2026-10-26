<?php

namespace App\Policies;

use App\Models\Inquiry;
use App\Models\User;

class InquiryPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Inquiry $inquiry): bool
    {
        return $user->belongsToTeam($inquiry->team);
    }

    public function update(User $user, Inquiry $inquiry): bool
    {
        return $user->belongsToTeam($inquiry->team);
    }
}
