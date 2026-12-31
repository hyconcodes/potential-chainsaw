<?php

namespace App\Notifications;

class SchoolVerificationNotification extends BarneeNotification
{
    public function __construct(public readonly bool $verified) {}

    protected function title(): string
    {
        return 'Campus verification';
    }

    protected function body(): string
    {
        return $this->verified
            ? 'Your campus email is verified.'
            : 'Your campus verification was removed.';
    }

    protected function url(): string
    {
        return route('settings');
    }

    protected function icon(): string
    {
        return 'shield';
    }

    protected function tag(): string
    {
        return 'school-verification';
    }
}
