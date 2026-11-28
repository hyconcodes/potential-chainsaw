<?php

namespace App\Services;

use App\Enums\OtpPurpose;
use App\Models\User;
use App\Notifications\SchoolVerificationNotification;
use InvalidArgumentException;

class SchoolVerificationService
{
    public function __construct(
        private readonly OtpService $otp,
        private readonly NotificationService $notifications,
    ) {}

    /**
     * Send a code to the school email. Returns seconds until a resend is allowed.
     */
    public function send(User $user, string $email): int
    {
        $email = $this->normalize($email);

        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('Enter a valid school email address.');
        }

        if ($user->profile?->school_id === null) {
            throw new InvalidArgumentException('Choose your school in onboarding before verifying it.');
        }

        return $this->otp->send($email, OtpPurpose::SchoolVerification);
    }

    public function verify(User $user, string $email, string $code): void
    {
        $email = $this->normalize($email);

        if (! $this->otp->verify($email, $code, OtpPurpose::SchoolVerification)) {
            throw new InvalidArgumentException('That code is not valid or has expired.');
        }

        $user->forceFill([
            'school_email' => $email,
            'school_verified_at' => now(),
        ])->save();

        $this->notifications->send($user, new SchoolVerificationNotification(verified: true));
    }

    public function revoke(User $user, AuditLogger $audit, ?User $actor = null): void
    {
        $email = $user->school_email;

        $user->forceFill([
            'school_email' => null,
            'school_verified_at' => null,
        ])->save();

        $audit->record('school.verification_revoked', $user, [
            'school_email' => $email,
        ], $actor);

        $this->notifications->send($user, new SchoolVerificationNotification(verified: false));
    }

    private function normalize(string $email): string
    {
        return mb_strtolower(trim($email));
    }
}
