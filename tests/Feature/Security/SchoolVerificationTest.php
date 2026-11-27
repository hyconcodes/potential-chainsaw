<?php

use App\Enums\OtpPurpose;
use App\Mail\OtpMail;
use App\Models\AuditLog;
use App\Models\School;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\OtpService;
use App\Services\SchoolVerificationService;
use Illuminate\Support\Facades\Mail;

function schoolUser(): User
{
    $school = School::factory()->create();

    $user = User::factory()->onboarded()->create([
        'email' => 'student@example.com',
    ]);

    $user->profile->forceFill(['school_id' => $school->getKey()])->save();

    return $user->fresh(['profile']);
}

it('sends a code to the school email and marks the user verified', function () {
    Mail::fake();

    $user = schoolUser();
    $service = app(SchoolVerificationService::class);

    $wait = $service->send($user, '  Student@UNILAG.edu.ng ');

    expect($wait)->toBe(0);

    $mail = Mail::sent(OtpMail::class)->last();

    expect($mail)->not->toBeNull()
        ->and($mail->purpose)->toBe(OtpPurpose::SchoolVerification);

    $service->verify($user, 'student@unilag.edu.ng', $mail->code);

    $user->refresh();

    expect($user->school_email)->toBe('student@unilag.edu.ng')
        ->and($user->school_verified_at)->not->toBeNull()
        ->and($user->isSchoolVerified())->toBeTrue();
});

it('rejects an invalid or expired school code', function () {
    Mail::fake();

    $user = schoolUser();
    $service = app(SchoolVerificationService::class);

    $service->send($user, 'student@unilag.edu.ng');
    $mail = Mail::sent(OtpMail::class)->last();

    expect(fn () => $service->verify($user, 'student@unilag.edu.ng', '000000'))
        ->toThrow(InvalidArgumentException::class);

    expect($user->fresh()->school_verified_at)->toBeNull();

    $service->verify($user, 'student@unilag.edu.ng', $mail->code);

    expect($user->fresh()->school_verified_at)->not->toBeNull();
});

it('requires a school on the profile before verification', function () {
    Mail::fake();

    $user = User::factory()->onboarded()->create();
    $user->profile->forceFill(['school_id' => null])->save();

    expect(fn () => app(SchoolVerificationService::class)->send($user->fresh(['profile']), 'student@unilag.edu.ng'))
        ->toThrow(InvalidArgumentException::class);

    Mail::assertNothingSent();
});

it('rejects a malformed school email', function () {
    $user = schoolUser();

    expect(fn () => app(SchoolVerificationService::class)->send($user, 'not-an-email'))
        ->toThrow(InvalidArgumentException::class);
});

it('enforces the OTP resend cooldown', function () {
    Mail::fake();

    $user = schoolUser();
    $service = app(SchoolVerificationService::class);

    $service->send($user, 'student@unilag.edu.ng');
    $wait = $service->send($user, 'student@unilag.edu.ng');

    expect($wait)->toBeGreaterThan(0)
        ->and(app(OtpService::class)->resendAvailableIn('student@unilag.edu.ng', OtpPurpose::SchoolVerification))->toBeGreaterThan(0);
});

it('lets an admin revoke a school verification with an audit entry', function () {
    $admin = User::factory()->admin()->create();
    $user = User::factory()->schoolVerified('student@unilag.edu.ng')->create();

    $this->actingAs($admin);

    app(SchoolVerificationService::class)->revoke($user, app(AuditLogger::class));

    $user->refresh();

    expect($user->school_verified_at)->toBeNull()
        ->and($user->school_email)->toBeNull();

    $log = AuditLog::query()->where('action', 'school.verification_revoked')->first();

    expect($log)->not->toBeNull()
        ->and($log->user_id)->toBe($admin->id)
        ->and($log->subject_id)->toBe($user->id)
        ->and($log->meta['school_email'])->toBe('student@unilag.edu.ng');
});
