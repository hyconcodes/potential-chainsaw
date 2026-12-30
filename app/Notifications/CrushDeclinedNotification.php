<?php

namespace App\Notifications;

use App\Models\Crush;

class CrushDeclinedNotification extends BarneeNotification
{
    public function __construct(public readonly Crush $crush) {}

    protected function title(): string
    {
        return 'Crush declined';
    }

    protected function body(): string
    {
        return 'Your Crush was declined. Open the app to see their reason.';
    }

    protected function url(): string
    {
        return route('crushes.index');
    }

    protected function icon(): string
    {
        return 'crush';
    }

    protected function tag(): string
    {
        return 'crush-'.$this->crush->getKey();
    }
}
