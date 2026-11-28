<?php

namespace App\Notifications;

use App\Models\User;

class NewFollowerNotification extends BarneeNotification
{
    public function __construct(public readonly User $follower) {}

    protected function title(): string
    {
        return 'New follower';
    }

    protected function body(): string
    {
        return 'You have a new follower.';
    }

    protected function url(): string
    {
        return route('profiles.show', $this->follower->username);
    }

    protected function icon(): string
    {
        return 'user';
    }

    protected function tag(): string
    {
        return 'follower';
    }
}
