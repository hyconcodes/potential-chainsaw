<?php

namespace App\Notifications;

class ProfileUnlockedNotification extends BarneeNotification
{
    protected function title(): string
    {
        return 'Profile unlocked';
    }

    protected function body(): string
    {
        return 'Someone unlocked your profile.';
    }

    protected function url(): string
    {
        return route('wallet');
    }

    protected function icon(): string
    {
        return 'unlock';
    }

    protected function tag(): string
    {
        return 'profile-unlocked';
    }
}
