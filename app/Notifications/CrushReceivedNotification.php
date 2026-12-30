<?php

namespace App\Notifications;

use App\Models\Crush;

class CrushReceivedNotification extends BarneeNotification
{
    public function __construct(public readonly Crush $crush) {}

    protected function title(): string
    {
        return 'New Crush';
    }

    protected function body(): string
    {
        return 'Someone sent you a Crush.';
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
