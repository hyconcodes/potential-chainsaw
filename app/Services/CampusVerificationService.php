<?php

namespace App\Services;

use App\Enums\OtpPurpose;
use App\Models\CampusEmailDomain;
use App\Models\Otp;
use App\Models\User;
use App\Notifications\SchoolVerificationNotification;
use Illuminate\Support\Facades\RateLimiter;
use InvalidArgumentException;

class CampusVerificationService
{
    private const SENDS_PER_HOUR = 5;

    public function __construct(
        private readonly OtpService $otp,
        private readonly SettingsService $settings,
        private readonly NotificationService $notifications,
    ) {}

    public function enabled(): bool
    {
        return (bool) $this->settings->get('campus_verification_enabled');
    }

    /**
     * Send a code to an allowlisted institutional email.
     *
     * @return int Seconds until a resend is allowed. Zero means it was sent.
     */
    public function send(User $user, string $email): int
    {
        $this->assertEnabled();

        $email = $this->normalize($email);

        $this->domainFor($email);
        $this->assertRateAllowed($user);

        $wait = $this->otp->send($email, OtpPurpose::SchoolVerification);

        if ($wait === 0) {
            RateLimiter::hit($this->rateKey($user), 3600);
        }

        return $wait;
    }

    public function verify(User $user, string $email, string $code): void
    {
        $this->assertEnabled();

        $email = $this->normalize($email);
        $domain = $this->domainFor($email);

        if (! $this->otp->verify($email, trim($code), OtpPurpose::SchoolVerification)) {
            throw new InvalidArgumentException('That code is not valid or has expired.');
        }

        $hash = $this->hash($email);

        $taken = User::query()
            ->where('campus_email_hash', $hash)
            ->whereKeyNot($user->getKey())
            ->exists();

        if ($taken) {
            throw new InvalidArgumentException('This campus email is already linked to another account.');
        }

        $user->forceFill([
            'campus_email_domain' => $domain->domain,
            'campus_institution' => $domain->institution_name,
            'campus_email_hash' => $hash,
            'campus_verified_at' => now(),
            'school_email' => null,
            'school_verified_at' => null,
        ])->save();

        Otp::query()
            ->where('identifier', $email)
            ->where('purpose', OtpPurpose::SchoolVerification)
            ->delete();

        $this->notifications->send($user, new SchoolVerificationNotification(verified: true));
    }

    public function revoke(User $user, AuditLogger $audit, ?User $actor = null): void
    {
        $before = [
            'campus_email_domain' => $user->campus_email_domain,
            'campus_institution' => $user->campus_institution,
        ];

        $user->forceFill([
            'campus_email_domain' => null,
            'campus_institution' => null,
            'campus_email_hash' => null,
            'campus_verified_at' => null,
        ])->save();

        $audit->record('campus.verification_revoked', $user, $before, $actor);

        $this->notifications->send($user, new SchoolVerificationNotification(verified: false));
    }

    /**
     * The active domain row an email belongs to.
     */
    public function domainFor(string $email): CampusEmailDomain
    {
        $email = $this->normalize($email);

        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('Enter a valid campus email address.');
        }

        $emailDomain = str($email)->after('@')->lower()->value();

        if (! str_ends_with($emailDomain, '.edu.ng')) {
            throw new InvalidArgumentException('Campus emails must end in .edu.ng.');
        }

        $domain = CampusEmailDomain::query()
            ->active()
            ->get()
            ->first(fn (CampusEmailDomain $candidate): bool => $candidate->matches($emailDomain));

        if ($domain === null) {
            throw new InvalidArgumentException('That campus email domain is not on our list yet.');
        }

        return $domain;
    }

    public function institutionFor(string $email): string
    {
        return $this->domainFor($email)->institution_name;
    }

    private function assertEnabled(): void
    {
        if (! $this->enabled()) {
            throw new InvalidArgumentException('Campus verification is not available right now.');
        }
    }

    private function assertRateAllowed(User $user): void
    {
        $key = $this->rateKey($user);

        if (RateLimiter::tooManyAttempts($key, self::SENDS_PER_HOUR)) {
            throw new InvalidArgumentException(
                'Too many campus email codes. Try again in '.RateLimiter::availableIn($key).' seconds.',
            );
        }
    }

    private function normalize(string $email): string
    {
        return mb_strtolower(trim($email));
    }

    private function hash(string $email): string
    {
        return hash_hmac('sha256', $email, (string) config('app.key'));
    }

    private function rateKey(User $user): string
    {
        return 'campus-otp:'.$user->getKey();
    }
}
