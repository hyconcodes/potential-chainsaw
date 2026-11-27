<?php

namespace App\Policies;

use App\Models\Comment;
use App\Models\User;

class CommentPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Comment $comment): bool
    {
        return ! $user->isBlockedWith($comment->user)
            && $comment->post()->exists();
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, Comment $comment): bool
    {
        return $user->is($comment->user);
    }

    public function delete(User $user, Comment $comment): bool
    {
        return $user->is($comment->user) || $user->isAdmin();
    }

    public function like(User $user, Comment $comment): bool
    {
        return $this->view($user, $comment);
    }

    public function reply(User $user, Comment $comment): bool
    {
        return $this->view($user, $comment);
    }

    public function restore(User $user, Comment $comment): bool
    {
        return $user->isAdmin();
    }

    public function forceDelete(User $user, Comment $comment): bool
    {
        return $user->isAdmin();
    }
}
