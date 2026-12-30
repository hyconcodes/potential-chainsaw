<?php

namespace App\Notifications;

use App\Models\Conversation;
use App\Models\Crush;

class CrushAcceptedNotification extends BarneeNotification
{
    public function __construct(
        public readonly Crush $crush,
        public readonly Conversation $conversation,
    ) {}

    protected function title(): string
    {
        return 'Crush accepted';
    }

    protected function body(): string
    {
        return 'Your Crush was accepted. Open the chat to say hello.';
    }

    protected function url(): string
    {
        return route('chats.show', $this->conversation);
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
