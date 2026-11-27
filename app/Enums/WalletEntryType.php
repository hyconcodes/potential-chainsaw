<?php

namespace App\Enums;

enum WalletEntryType: string
{
    case Purchase = 'purchase';
    case UnlockCharge = 'unlock_charge';
    case UnlockEarning = 'unlock_earning';
    case MessageCharge = 'message_charge';
    case PlatformFee = 'platform_fee';
    case TransferOut = 'transfer_out';
    case TransferIn = 'transfer_in';
    case TransferFee = 'transfer_fee';
    case WithdrawalHold = 'withdrawal_hold';
    case WithdrawalReverse = 'withdrawal_reverse';
    case WithdrawalFee = 'withdrawal_fee';
    case Adjustment = 'adjustment';

    public function label(): string
    {
        return str($this->value)->replace('_', ' ')->title()->toString();
    }
}
