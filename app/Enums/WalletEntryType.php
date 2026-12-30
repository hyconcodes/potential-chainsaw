<?php

namespace App\Enums;

enum WalletEntryType: string
{
    case Purchase = 'purchase';
    case UnlockCharge = 'unlock_charge';
    case UnlockEarning = 'unlock_earning';
    case MessageCharge = 'message_charge';
    case CrushCharge = 'crush_charge';
    case CrushFee = 'crush_fee';
    case CrushPayout = 'crush_payout';
    case CrushEarning = 'crush_earning';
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
        return match ($this) {
            self::CrushCharge => 'Crush sent',
            self::CrushFee => 'Crush platform fee',
            self::CrushPayout => 'Crush payout',
            self::CrushEarning => 'Crush received',
            default => str($this->value)->replace('_', ' ')->title()->toString(),
        };
    }
}
