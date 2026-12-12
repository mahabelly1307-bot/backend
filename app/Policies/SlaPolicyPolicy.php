<?php

namespace App\Policies;

use App\Models\User;
use App\Models\SlaPolicy;

class SlaPolicyPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active
            && $user->hasAnyRole([
                'admin',
                'manager',
                'technician',
            ]);
    }

    public function view(User $user, SlaPolicy $slaPolicy): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, SlaPolicy $slaPolicy): bool
    {
        return $user->is_active
            && $user->isAdmin();
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function delete(User $user, SlaPolicy $slaPolicy): bool
    {
        return false;
    }
}