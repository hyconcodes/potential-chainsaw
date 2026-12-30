<?php

use App\Models\User;
use Livewire\Livewire;

it('redirects an unconsented member to the consent screen', function () {
    $user = User::factory()->onboarded()->unconsented()->create();

    $this->actingAs($user)
        ->get(route('home'))
        ->assertRedirect(route('consent.show'));
});

it('gates onboarding behind consent', function () {
    $user = User::factory()->unconsented()->create();

    $this->actingAs($user)
        ->get(route('onboarding'))
        ->assertRedirect(route('consent.show'));
});

it('records the current consent version and continues', function () {
    $user = User::factory()->onboarded()->unconsented()->create();

    $this->actingAs($user);

    Livewire::test('pages::consent')
        ->assertSee('Your profile is public by default')
        ->assertSee('Incognito')
        ->set('accepted', true)
        ->call('accept')
        ->assertHasNoErrors()
        ->assertRedirect(route('home'));

    $user->refresh();

    expect($user->terms_accepted_at)->not->toBeNull()
        ->and($user->privacy_accepted_at)->not->toBeNull()
        ->and($user->consent_version)->toBe(config('legal.version'))
        ->and($user->hasAcceptedConsent())->toBeTrue();
});

it('requires the consent checkbox', function () {
    $user = User::factory()->onboarded()->unconsented()->create();

    $this->actingAs($user);

    Livewire::test('pages::consent')
        ->call('accept')
        ->assertHasErrors(['accepted']);

    expect($user->fresh()->terms_accepted_at)->toBeNull();
});

it('asks again when the consent version changes', function () {
    $user = User::factory()->onboarded()->create(['consent_version' => 'an-old-version']);

    $this->actingAs($user)
        ->get(route('home'))
        ->assertRedirect(route('consent.show'));
});

it('sends an already consented member away from the consent screen', function () {
    $user = User::factory()->onboarded()->create();

    $this->actingAs($user)
        ->get(route('consent.show'))
        ->assertRedirect(route('home'));
});

it('exempts administrators from the consent gate', function () {
    $admin = User::factory()->admin()->unconsented()->create();

    $this->actingAs($admin)
        ->get(route('admin.dashboard'))
        ->assertOk();
});

it('shows the legal pages to guests', function () {
    $this->get(route('legal.terms'))
        ->assertOk()
        ->assertSee('Terms of use')
        ->assertSee('Crushes are charged when sent');

    $this->get(route('legal.privacy'))
        ->assertOk()
        ->assertSee('Privacy Policy')
        ->assertSee('Incognito hides you from the Discover grid');
});
