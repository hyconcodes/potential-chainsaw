<?php

use App\Enums\Gender;
use App\Mail\OtpMail;
use App\Models\Otp;
use App\Models\User;
use App\Services\OtpService;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Livewire\Livewire;

it('greets guests with the welcome screen', function () {
    $this->get('/')
        ->assertOk()
        ->assertSee(config('app.name'))
        ->assertSee('(BAR-nee)')
        ->assertDontSee('Barney');
});

it('renders the login screen for guests', function () {
    $this->get('/login')
        ->assertOk()
        ->assertSee('Welcome back')
        ->assertSee('Username')
        ->assertDontSee('name="email"', false);
});

it('redirects authenticated users away from the login screen', function () {
    $this->actingAs(User::factory()->onboarded()->create())
        ->get('/login')
        ->assertRedirect('/home');
});

it('registers a new account, starts verification and sends a code', function () {
    Mail::fake();

    $birthday = now()->subYears(22)->toDateString();

    Livewire::test('pages::register')
        ->set('username', 'Tobi_A')
        ->set('email', 'Tobi@Example.com')
        ->set('date_of_birth', $birthday)
        ->set('gender', 'male')
        ->set('password', 'password123')
        ->set('password_confirmation', 'password123')
        ->call('register')
        ->assertHasNoErrors()
        ->assertRedirect(route('verification.notice'));

    $this->assertAuthenticated();

    $user = User::query()->where('email', 'tobi@example.com')->firstOrFail();

    expect($user->username)->toBe('tobi_a')
        ->and($user->name)->toBe('tobi_a')
        ->and($user->email_verified_at)->toBeNull()
        ->and($user->profile->gender)->toBe(Gender::Male)
        ->and($user->profile->date_of_birth->toDateString())->toBe($birthday)
        ->and($user->profile->onboarded_at)->toBeNull();

    $this->assertDatabaseHas('otps', [
        'identifier' => 'tobi@example.com',
        'purpose' => 'email_verification',
        'consumed_at' => null,
    ]);

    Mail::assertSent(OtpMail::class);
});

it('rejects registration for an account under 18', function () {
    Livewire::test('pages::register')
        ->set('username', 'youngtobi')
        ->set('email', 'tobi@example.com')
        ->set('date_of_birth', now()->subYears(17)->toDateString())
        ->set('gender', 'male')
        ->set('password', 'password123')
        ->set('password_confirmation', 'password123')
        ->call('register')
        ->assertHasErrors(['date_of_birth']);

    $this->assertGuest();
    expect(User::query()->count())->toBe(0);
});

it('rejects a username that is already taken', function () {
    User::factory()->create(['username' => 'tobi']);

    Livewire::test('pages::register')
        ->set('username', 'tobi')
        ->set('email', 'tobi@example.com')
        ->set('date_of_birth', now()->subYears(22)->toDateString())
        ->set('gender', 'male')
        ->set('password', 'password123')
        ->set('password_confirmation', 'password123')
        ->call('register')
        ->assertHasErrors(['username']);

    expect(User::query()->count())->toBe(1);
});

it('rejects registration when the password confirmation does not match', function () {
    Livewire::test('pages::register')
        ->set('username', 'tobi')
        ->set('email', 'tobi@example.com')
        ->set('date_of_birth', now()->subYears(22)->toDateString())
        ->set('gender', 'male')
        ->set('password', 'password123')
        ->set('password_confirmation', 'different123')
        ->call('register')
        ->assertHasErrors(['password']);

    $this->assertGuest();
    expect(User::query()->count())->toBe(0);
});

it('logs a verified onboarded user in with username and password', function () {
    $user = User::factory()->onboarded()->create(['username' => 'tobi', 'email' => 'tobi@example.com']);

    Livewire::test('pages::login')
        ->set('username', 'TOBI')
        ->set('password', 'password')
        ->call('login')
        ->assertHasNoErrors()
        ->assertRedirect('/home');

    $this->assertAuthenticatedAs($user);
});

it('sends an unverified user to the verification screen after login', function () {
    $user = User::factory()->unverified()->create(['username' => 'tobi', 'email' => 'tobi@example.com']);

    Livewire::test('pages::login')
        ->set('username', 'tobi')
        ->set('password', 'password')
        ->call('login')
        ->assertHasNoErrors()
        ->assertRedirect(route('verification.notice'));

    $this->assertAuthenticatedAs($user);
});

it('sends a verified user without a finished profile to onboarding', function () {
    $user = User::factory()->create(['username' => 'tobi', 'email' => 'tobi@example.com']);

    Livewire::test('pages::login')
        ->set('username', 'tobi')
        ->set('password', 'password')
        ->call('login')
        ->assertHasNoErrors()
        ->assertRedirect(route('onboarding'));

    $this->assertAuthenticatedAs($user);
});

it('rejects invalid credentials', function () {
    User::factory()->create(['username' => 'tobi', 'email' => 'tobi@example.com']);

    Livewire::test('pages::login')
        ->set('username', 'tobi')
        ->set('password', 'wrong-password')
        ->call('login')
        ->assertHasErrors(['username']);

    $this->assertGuest();
});

it('throttles repeated failed login attempts', function () {
    User::factory()->create(['username' => 'tobi', 'email' => 'tobi@example.com']);

    foreach (range(1, 5) as $attempt) {
        Livewire::test('pages::login')
            ->set('username', 'tobi')
            ->set('password', 'wrong-password')
            ->call('login');
    }

    Livewire::test('pages::login')
        ->set('username', 'tobi')
        ->set('password', 'password')
        ->call('login')
        ->assertHasErrors(['username'])
        ->assertSee('Too many attempts');

    $this->assertGuest();
});

it('logs the user out', function () {
    $this->actingAs(User::factory()->onboarded()->create())
        ->post('/logout')
        ->assertRedirect(route('welcome'));

    $this->assertGuest();
});

it('sends a reset link for a registered email', function () {
    Notification::fake();

    $user = User::factory()->create(['email' => 'tobi@example.com']);

    Livewire::test('pages::forgot-password')
        ->set('email', 'tobi@example.com')
        ->call('sendResetLink')
        ->assertHasNoErrors();

    Notification::assertSentTo($user, ResetPassword::class);
});

it('resets the password with a valid token and signs the user in', function () {
    $user = User::factory()->onboarded()->create(['email' => 'tobi@example.com']);
    $token = Password::createToken($user);

    Livewire::test('pages::reset-password', ['token' => $token])
        ->set('email', 'tobi@example.com')
        ->set('password', 'new-password-123')
        ->set('password_confirmation', 'new-password-123')
        ->call('resetPassword')
        ->assertHasNoErrors()
        ->assertRedirect('/home');

    $this->assertAuthenticatedAs($user);

    expect(Hash::check('new-password-123', $user->fresh()->password))->toBeTrue();
});

it('protects the app pages from guests', function (string $path) {
    $this->get($path)->assertRedirect(route('login'));
})->with(['/home', '/feed', '/chats', '/me', '/onboarding']);

it('sends unverified members to the verification screen', function () {
    $this->actingAs(User::factory()->unverified()->create())
        ->get('/home')
        ->assertRedirect(route('verification.notice'));
});

it('verifies an email with the six digit code', function () {
    Mail::fake();

    $user = User::factory()->unverified()->create(['email' => 'tobi@example.com']);

    $code = null;

    app(OtpService::class)->send($user->email);

    Mail::assertSent(OtpMail::class, function (OtpMail $mail) use (&$code): bool {
        $code = $mail->code;

        return true;
    });

    expect($code)->toMatch('/^\d{6}$/');

    $this->actingAs($user);

    Livewire::test('pages::verify-email')
        ->set('code', $code)
        ->call('verify')
        ->assertHasNoErrors()
        ->assertRedirect(route('onboarding'));

    expect($user->fresh()->hasVerifiedEmail())->toBeTrue()
        ->and(Otp::query()->whereNotNull('consumed_at')->exists())->toBeTrue();
});

it('rejects a wrong or expired verification code', function () {
    Mail::fake();

    $user = User::factory()->unverified()->create(['email' => 'tobi@example.com']);

    app(OtpService::class)->send($user->email);

    Otp::query()->update(['expires_at' => now()->subMinute()]);

    $this->actingAs($user);

    Livewire::test('pages::verify-email')
        ->set('code', '000000')
        ->call('verify')
        ->assertHasErrors(['code']);

    expect($user->fresh()->hasVerifiedEmail())->toBeFalse();
});

it('throttles verification code resends', function () {
    Mail::fake();

    $user = User::factory()->unverified()->create(['email' => 'tobi@example.com']);

    app(OtpService::class)->send($user->email);

    $this->actingAs($user);

    Livewire::test('pages::verify-email')
        ->call('resend')
        ->assertDispatched('toast');

    expect(Otp::query()->count())->toBe(1);
});

it('uses the public reply-to address on legal pages', function () {
    expect(config('mail.reply_to.address'))->toBe('barnee.app@gmail.com');

    $this->get(route('legal.terms'))
        ->assertOk()
        ->assertSee('barnee.app@gmail.com');

    $this->get(route('legal.privacy'))
        ->assertOk()
        ->assertSee('barnee.app@gmail.com');
});
