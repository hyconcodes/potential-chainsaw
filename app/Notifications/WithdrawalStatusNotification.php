<?php

namespace App\Notifications;

use App\Enums\WithdrawalStatus;

class WithdrawalStatusNotification extends BarneeNotification
{
    public function __construct(public readonly WithdrawalStatus $status) {}

    protected function title(): string
    {
        return 'Withdrawal update';
    }

    protected function body(): string
    {
        return match ($this->status) {
            WithdrawalStatus::Paid => 'Your withdrawal was paid.',
            WithdrawalStatus::Failed => 'Your withdrawal could not be completed.',
            WithdrawalStatus::Pending => 'Your withdrawal is being processed.',
        };
    }

    protected function url(): string
    {
        return route('wallet');
    }

    protected function icon(): string
    {
        return 'bank';
    }

    protected function tag(): string
    {
        return 'withdrawal';
    }
}
