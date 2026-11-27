<?php

namespace App\Enums;

enum OtpPurpose: string
{
    case EmailVerification = 'email_verification';
    case SchoolVerification = 'school_verification';
    case Transfer = 'transfer';

    public function label(): string
    {
        return match ($this) {
            self::EmailVerification => 'email verification',
            self::SchoolVerification => 'school verification',
            self::Transfer => 'coin transfer',
        };
    }
}
