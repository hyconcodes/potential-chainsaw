<?php

namespace App\Notifications;

class TransferReceivedNotification extends BarneeNotification
{
    protected function title(): string
    {
        return 'Coins received';
    }

    protected function body(): string
    {
        return 'You received coins in your wallet.';
    }

    protected function url(): string
    {
        return route('wallet');
    }

    protected function icon(): string
    {
        return 'coin';
    }

    protected function tag(): string
    {
        return 'transfer-received';
    }
}
