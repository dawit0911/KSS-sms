<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->isActive() && $actor->hasPermission('users.view');
    }

    public function view(User $actor, User $target): bool
    {
        return $this->viewAny($actor)
            && ($actor->is($target) || $actor->canManage($target));
    }

    public function create(User $actor): bool
    {
        return $actor->isActive()
            && $actor->hasPermission('users.create')
            && $actor->assignableRoleSlugs() !== [];
    }

    public function suspend(User $actor, User $target): bool
    {
        return $actor->isActive()
            && $actor->hasPermission('users.suspend')
            && $actor->canManage($target);
    }

    public function reissueCode(User $actor, User $target): bool
    {
        return $actor->isActive()
            && $actor->hasPermission('users.reset_password')
            && $actor->canManage($target);
    }

    public function assignRoles(User $actor, User $target): bool
    {
        return $actor->isActive()
            && $actor->hasPermission('roles.assign')
            && $actor->canManage($target);
    }
}