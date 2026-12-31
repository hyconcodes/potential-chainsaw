<?php

use App\Enums\OtpPurpose;
use App\Mail\OtpMail;
use App\Models\AuditLog;
use App\Models\CampusEmailDomain;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\CampusVerificationService;
use App\Services\OtpService;
use App\Services\SettingsService;
use Illuminate\Support\Facades\Mail;

function campusDomain(string $domain = 'bouesti.edu.ng'): CampusEmailDomain
{
    app(SettingsService::class)->set('campus_verification_enabled', true);

    return CampusEmailDomain::factory()->create([
        'domain' => $domain,
        'institution_name' => 'Bamidele Olumilua University of Education, Science and Technology',
    ]);
}

function campusUser(): User
{
    return User::factory()->onboarded()->create();
}

it('sends a code to an allowlisted campus email and verifies it', function () {
    Mail::fake();

    $domain = campusDomain();
    $user = campusUser();
    $service = app(CampusVerificationService::class);

    $wait = $service->send($user, '  Student@BOUESTI.edu.ng ');

    expect($wait)->toBe(0);

    $mail = Mail::sent(OtpMail::class)->last();

    expect($mail)->not->toBeNull()
        ->and($mail->purpose)->toBe(OtpPurpose::SchoolVerification);

    $service->verify($user, 'student@bouesti.edu.ng', $mail->code);

    $user->refresh();

    expect($user->campus_email_domain)->toBe($domain->domain)
        ->and($user->campus_institution)->toBe($domain->institution_name)
        ->and($user->campus_verified_at)->not->toBeNull()
        ->and($user->campus_email_hash)->not->toBeNull()
        ->and($user->school_email)->toBeNull()
        ->and($user->isCampusVerified())->toBeTrue();

    expect($user->notifications()->first()->data['title'])->toBe('Campus verification');
});

it('rejects an invalid or expired campus code', function () {
    Mail::fake();

    campusDomain();
    $user = campusUser();
    $service = app(CampusVerificationService::class);

    $service->send($user, 'student@bouesti.edu.ng');
    $mail = Mail::sent(OtpMail::class)->last();

    expect(fn () => $service->verify($user, 'student@bouesti.edu.ng', '000000'))
        ->toThrow(InvalidArgumentException::class);

    expect($user->fresh()->campus_verified_at)->toBeNull();

    $service->verify($user, 'student@bouesti.edu.ng', $mail->code);

    expect($user->fresh()->campus_verified_at)->not->toBeNull();
});

it('accepts a subdomain of an allowlisted campus domain', function () {
    Mail::fake();

    campusDomain();

    $user = campusUser();

    expect(app(CampusVerificationService::class)->send($user, 'student@stu.bouesti.edu.ng'))->toBe(0);

    Mail::assertSent(OtpMail::class);
});

it('rejects malformed, public and unknown domains', function (string $email) {
    Mail::fake();

    campusDomain();

    $user = campusUser();

    expect(fn () => app(CampusVerificationService::class)->send($user, $email))
        ->toThrow(InvalidArgumentException::class);

    Mail::assertNothingSent();
})->with([
    'not-an-email',
    'student@gmail.com',
    'student@bouesti.com',
    'student@unknown.edu.ng',
]);

it('does nothing while campus verification is switched off', function () {
    Mail::fake();

    CampusEmailDomain::factory()->create(['domain' => 'bouesti.edu.ng']);

    $user = campusUser();

    expect(fn () => app(CampusVerificationService::class)->send($user, 'student@bouesti.edu.ng'))
        ->toThrow(InvalidArgumentException::class, 'Campus verification is not available right now.');

    Mail::assertNothingSent();
});

it('enforces the OTP resend cooldown', function () {
    Mail::fake();

    campusDomain();
    $user = campusUser();
    $service = app(CampusVerificationService::class);

    $service->send($user, 'student@bouesti.edu.ng');
    $wait = $service->send($user, 'student@bouesti.edu.ng');

    expect($wait)->toBeGreaterThan(0)
        ->and(app(OtpService::class)->resendAvailableIn('student@bouesti.edu.ng', OtpPurpose::SchoolVerification))->toBeGreaterThan(0);
});

it('refuses a campus email already linked to another account', function () {
    Mail::fake();

    campusDomain();
    $first = campusUser();
    $second = campusUser();
    $service = app(CampusVerificationService::class);

    $service->send($first, 'student@bouesti.edu.ng');
    $service->verify($first, 'student@bouesti.edu.ng', Mail::sent(OtpMail::class)->last()->code);

    $this->travel(61)->seconds();

    $service->send($second, 'student@bouesti.edu.ng');

    expect(fn () => $service->verify($second, 'student@bouesti.edu.ng', Mail::sent(OtpMail::class)->last()->code))
        ->toThrow(InvalidArgumentException::class, 'already linked to another account');
});

it('lets an admin revoke campus verification with an audit entry', function () {
    $admin = User::factory()->admin()->create();
    $user = User::factory()->schoolVerified('student@bouesti.edu.ng')->create();

    $this->actingAs($admin);

    app(CampusVerificationService::class)->revoke($user, app(AuditLogger::class));

    $user->refresh();

    expect($user->campus_verified_at)->toBeNull()
        ->and($user->campus_email_domain)->toBeNull()
        ->and($user->campus_institution)->toBeNull()
        ->and($user->campus_email_hash)->toBeNull();

    $log = AuditLog::query()->where('action', 'campus.verification_revoked')->first();

    expect($log)->not->toBeNull()
        ->and($log->user_id)->toBe($admin->id)
        ->and($log->subject_id)->toBe($user->id)
        ->and($log->meta['campus_email_domain'])->toBe('bouesti.edu.ng');
});
