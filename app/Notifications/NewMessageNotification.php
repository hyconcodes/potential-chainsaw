<?php

namespace App\Notifications;

use App\Models\Conversation;

class NewMessageNotification extends BarneeNotification
{
    public function __construct(public readonly Conversation $conversation) {}

    protected function title(): string
    {
        return 'New message';
    }

    protected function body(): string
    {
        return 'You have a new message.';
    }

    protected function url(): string
    {
        return route('chats.show', $this->conversation);
    }

    protected function icon(): string
    {
        return 'chat';
    }

    protected function tag(): string
    {
        return 'conversation-'.$this->conversation->getKey();
    }
}
