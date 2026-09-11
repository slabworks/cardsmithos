<?php

namespace App\Policies;

use App\Models\Card;
use App\Models\User;

class CardPolicy
{
    public function view(User $user, Card $card): bool
    {
        return $user->belongsToTeam($card->submission->team);
    }

    public function update(User $user, Card $card): bool
    {
        return $user->belongsToTeam($card->submission->team);
    }

    public function delete(User $user, Card $card): bool
    {
        return $user->belongsToTeam($card->submission->team);
    }
}
