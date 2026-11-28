<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin();
    }

    /**
     * Moderators cannot act on themselves or another admin.
     */
    public function moderate(User $user, User $target): bool
    {
        return $user->isAdmin()
            && ! $user->is($target)
            && ! $target->isAdmin();
    }

    public function changeUsername(User $user, User $target): bool
    {
        return $this->moderate($user, $target);
    }
}
