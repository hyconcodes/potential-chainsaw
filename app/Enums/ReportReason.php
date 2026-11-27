<?php

namespace App\Enums;

enum ReportReason: string
{
    case Harassment = 'harassment';
    case Nudity = 'nudity';
    case Spam = 'spam';
    case Scam = 'scam';
    case Underage = 'underage';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Harassment => 'Harassment or bullying',
            self::Nudity => 'Sexual content',
            self::Spam => 'Spam or fake account',
            self::Scam => 'Scam or fraud',
            self::Underage => 'Underage user',
            self::Other => 'Something else',
        };
    }

    /**
     * @return array<int, array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(
            fn (self $reason): array => ['value' => $reason->value, 'label' => $reason->label()],
            self::cases(),
        );
    }
}
