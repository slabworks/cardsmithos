<?php

namespace App\Policies;

use App\Models\Todo;
use App\Models\User;

class TodoPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, Todo $todo): bool
    {
        return $user->belongsToTeam($todo->team);
    }

    public function delete(User $user, Todo $todo): bool
    {
        return $user->belongsToTeam($todo->team);
    }
}
