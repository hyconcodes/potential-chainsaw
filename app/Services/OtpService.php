<?php

namespace App\Services;

use App\Enums\OtpPurpose;
use App\Mail\OtpMail;
use App\Models\Otp;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;

class OtpService
{
    /**
     * How long a member must wait before requesting another code.
     */
    public const RESEND_SECONDS = 60;

    /**
     * How long a code stays valid.
     */
    public const EXPIRY_MINUTES = 10;

    /**
     * Wrong guesses allowed before a code is burned.
     */
    public const MAX_ATTEMPTS = 5;

    /**
     * Send a fresh code unless one was sent moments ago.
     *
     * @return int Seconds until a resend is allowed. Zero means it was sent.
     */
    public function send(string $identifier, OtpPurpose $purpose = OtpPurpose::EmailVerification): int
    {
        $identifier = mb_strtolower(trim($identifier));

        $wait = $this->resendAvailableIn($identifier, $purpose);

        if ($wait > 0) {
            return $wait;
        }

        // Only the newest code should work, so retire older unused ones.
        Otp::query()
            ->where('identifier', $identifier)
            ->where('purpose', $purpose)
            ->whereNull('consumed_at')
            ->update(['consumed_at' => now()]);

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        Otp::create([
            'identifier' => $identifier,
            'purpose' => $purpose,
            'code_hash' => Hash::make($code),
            'attempts' => 0,
            'expires_at' => now()->addMinutes(self::EXPIRY_MINUTES),
        ]);

        Mail::to($identifier)->send(new OtpMail($code, $purpose));

        return 0;
    }

    /**
     * Check a submitted code. Codes are single use and burn after five misses.
     */
    public function verify(string $identifier, string $code, OtpPurpose $purpose = OtpPurpose::EmailVerification): bool
    {
        $identifier = mb_strtolower(trim($identifier));
        $code = trim($code);

        $otp = Otp::query()
            ->where('identifier', $identifier)
            ->where('purpose', $purpose)
            ->whereNull('consumed_at')
            ->latest('id')
            ->first();

        if ($otp === null || $otp->isExpired() || ! $otp->hasAttemptsLeft()) {
            return false;
        }

        $otp->increment('attempts');

        if (! Hash::check($code, $otp->code_hash)) {
            return false;
        }

        $otp->forceFill(['consumed_at' => now()])->save();

        return true;
    }

    /**
     * Seconds left before another code can be requested, or zero.
     */
    public function resendAvailableIn(string $identifier, OtpPurpose $purpose = OtpPurpose::EmailVerification): int
    {
        $latest = Otp::query()
            ->where('identifier', mb_strtolower(trim($identifier)))
            ->where('purpose', $purpose)
            ->latest('id')
            ->first();

        if ($latest === null) {
            return 0;
        }

        $availableAt = $latest->created_at->copy()->addSeconds(self::RESEND_SECONDS);

        return max(0, (int) ceil(now()->diffInSeconds($availableAt, false)));
    }
}
