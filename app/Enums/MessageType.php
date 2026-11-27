<?php

namespace App\Enums;

enum MessageType: string
{
    case Hi = 'hi';
    case Text = 'text';

    public function label(): string
    {
        return match ($this) {
            self::Hi => 'Hi',
            self::Text => 'Message',
        };
    }
}
