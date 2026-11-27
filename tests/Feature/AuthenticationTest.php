<?php

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Hash;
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
        ->assertSee('Welcome back');
});

it('redirects authenticated users away from the login screen', function () {
    $this->actingAs(User::factory()->create())
        ->get('/login')
        ->assertRedirect('/home');
});

it('registers a new account and logs the user in', function () {
    Livewire::test('pages::register')
        ->set('name', 'Tobi Adeyemi')
        ->set('email', 'Tobi@Example.com')
        ->set('password', 'password123')
        ->set('password_confirmation', 'password123')
        ->call('register')
        ->assertHasNoErrors()
        ->assertRedirect('/home');

    $this->assertAuthenticated();

    $this->assertDatabaseHas('users', [
        'name' => 'Tobi Adeyemi',
        'email' => 'tobi@example.com',
        'role' => 'user',
    ]);
});

it('rejects registration when the password confirmation does not match', function () {
    Livewire::test('pages::register')
        ->set('name', 'Tobi Adeyemi')
        ->set('email', 'tobi@example.com')
        ->set('password', 'password123')
        ->set('password_confirmation', 'different123')
        ->call('register')
        ->assertHasErrors(['password']);

    $this->assertGuest();
    expect(User::query()->count())->toBe(0);
});

it('logs a user in with valid credentials', function () {
    $user = User::factory()->create(['email' => 'tobi@example.com']);

    Livewire::test('pages::login')
        ->set('email', 'TOBI@example.com')
        ->set('password', 'password')
        ->call('login')
        ->assertHasNoErrors()
        ->assertRedirect('/home');

    $this->assertAuthenticatedAs($user);
});

it('rejects invalid credentials', function () {
    User::factory()->create(['email' => 'tobi@example.com']);

    Livewire::test('pages::login')
        ->set('email', 'tobi@example.com')
        ->set('password', 'wrong-password')
        ->call('login')
        ->assertHasErrors(['email']);

    $this->assertGuest();
});

it('throttles repeated failed login attempts', function () {
    User::factory()->create(['email' => 'tobi@example.com']);

    foreach (range(1, 5) as $attempt) {
        Livewire::test('pages::login')
            ->set('email', 'tobi@example.com')
            ->set('password', 'wrong-password')
            ->call('login');
    }

    Livewire::test('pages::login')
        ->set('email', 'tobi@example.com')
        ->set('password', 'password')
        ->call('login')
        ->assertHasErrors(['email'])
        ->assertSee('Too many attempts');

    $this->assertGuest();
});

it('logs the user out', function () {
    $this->actingAs(User::factory()->create())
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

it('resets the password with a valid token', function () {
    $user = User::factory()->create(['email' => 'tobi@example.com']);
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
})->with(['/home', '/feed', '/chats', '/me']);
