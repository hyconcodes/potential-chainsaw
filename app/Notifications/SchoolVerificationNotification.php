<?php

namespace App\Notifications;

class SchoolVerificationNotification extends BarneeNotification
{
    public function __construct(public readonly bool $verified) {}

    protected function title(): string
    {
        return 'School verification';
    }

    protected function body(): string
    {
        return $this->verified
            ? 'Your school email is verified.'
            : 'Your school verification was removed.';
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
