<?php

namespace App\Enums;

enum WalletBucket: string
{
    case Purchased = 'purchased';
    case Earned = 'earned';

    /**
     * The wallet column that holds this bucket's balance.
     */
    public function column(): string
    {
        return $this->value.'_balance';
    }

    public function label(): string
    {
        return match ($this) {
            self::Purchased => 'Purchased',
            self::Earned => 'Earned',
        };
    }
}
