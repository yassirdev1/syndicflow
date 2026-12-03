<?php

namespace App\Policies;

use App\Models\Residence;
use App\Models\User;

class ResidencePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->tenant_id !== null;
    }

    public function view(User $user, Residence $residence): bool
    {
        return (int) $user->tenant_id === (int) $residence->tenant_id;
    }

    public function create(User $user): bool
    {
        return $user->tenant_id !== null;
    }

    public function update(User $user, Residence $residence): bool
    {
        return (int) $user->tenant_id === (int) $residence->tenant_id;
    }

    public function delete(User $user, Residence $residence): bool
    {
        return (int) $user->tenant_id === (int) $residence->tenant_id;
    }
}
