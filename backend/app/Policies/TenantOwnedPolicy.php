<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class TenantOwnedPolicy
{
    private function managesTenant(User $user): bool
    {
        return $user->tenant_id !== null && in_array($user->role, ['admin', 'accountant'], true);
    }

    public function viewAny(User $user): bool
    {
        return $this->managesTenant($user);
    }

    public function create(User $user): bool
    {
        return $this->managesTenant($user);
    }

    public function view(User $user, Model $model): bool
    {
        return $this->managesTenant($user) && (int) $user->tenant_id === (int) $model->getAttribute('tenant_id');
    }

    public function update(User $user, Model $model): bool
    {
        return $this->view($user, $model);
    }

    public function delete(User $user, Model $model): bool
    {
        return $this->view($user, $model) && $user->role === 'admin';
    }
}
