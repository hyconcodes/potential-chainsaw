<?php

use App\Livewire\CampusVerificationPrompt;
use App\Mail\OtpMail;
use App\Models\CampusEmailDomain;
use App\Models\User;
use App\Services\SettingsService;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;

it('shows the campus sheet once per session for an unverified member', function () {
    app(SettingsService::class)->set('campus_verification_enabled', true);

    $user = User::factory()->onboarded()->create();

    $this->actingAs($user);

    Livewire::test(CampusVerificationPrompt::class)
        ->assertSet('show', true)
        ->assertSee('Verify your campus email');

    Livewire::test(CampusVerificationPrompt::class)
        ->assertSet('show', false);
});

it('shows nothing when campus verification is off', function () {
    $user = User::factory()->onboarded()->create();

    $this->actingAs($user);

    Livewire::test(CampusVerificationPrompt::class)
        ->assertSet('show', false)
        ->assertDontSee('Verify your campus email')
        ->assertDontSee('Campus');
});

it('shows nothing to verified members or administrators', function () {
    app(SettingsService::class)->set('campus_verification_enabled', true);

    $verified = User::factory()->schoolVerified()->create();
    $admin = User::factory()->admin()->create();

    $this->actingAs($verified);
    Livewire::test(CampusVerificationPrompt::class)->assertSet('show', false);

    $this->actingAs($admin);
    Livewire::test(CampusVerificationPrompt::class)->assertSet('show', false);
});

it('sends and verifies a campus code from the sheet', function () {
    Mail::fake();

    app(SettingsService::class)->set('campus_verification_enabled', true);
    CampusEmailDomain::factory()->create([
        'domain' => 'bouesti.edu.ng',
        'institution_name' => 'Bamidele Olumilua University',
    ]);

    $user = User::factory()->onboarded()->create();
    $this->actingAs($user);

    $component = Livewire::test(CampusVerificationPrompt::class)
        ->set('email', 'student@bouesti.edu.ng')
        ->call('sendCode')
        ->assertSet('step', 'code')
        ->assertSet('institution', 'Bamidele Olumilua University')
        ->assertSee('Bamidele Olumilua University');

    $mail = Mail::sent(OtpMail::class)->last();

    $component
        ->set('code', $mail->code)
        ->call('verify')
        ->assertSet('show', false)
        ->assertDispatched('toast', message: 'Campus email verified.');

    expect($user->fresh()->isCampusVerified())->toBeTrue();
});

it('shows the domain error inside the sheet', function () {
    Mail::fake();

    app(SettingsService::class)->set('campus_verification_enabled', true);
    CampusEmailDomain::factory()->create(['domain' => 'bouesti.edu.ng']);

    $user = User::factory()->onboarded()->create();
    $this->actingAs($user);

    Livewire::test(CampusVerificationPrompt::class)
        ->set('email', 'student@gmail.com')
        ->call('sendCode')
        ->assertSee('Campus emails must end in .edu.ng.');

    Mail::assertNothingSent();
});
