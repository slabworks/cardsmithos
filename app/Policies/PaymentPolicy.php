<?php

namespace App\Policies;

use App\Models\Payment;
use App\Models\User;

class PaymentPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, Payment $payment): bool
    {
        return $user->belongsToTeam($payment->team);
    }

    public function delete(User $user, Payment $payment): bool
    {
        return $user->belongsToTeam($payment->team);
    }
}
