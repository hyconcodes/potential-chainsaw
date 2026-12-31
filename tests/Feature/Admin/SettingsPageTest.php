<?php

use App\Models\User;
use App\Services\SettingsService;
use Livewire\Livewire;

it('lets an administrator save settings', function () {
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test('pages::admin.settings')
        ->set('form.message_cost_coins', '5')
        ->set('form.max_photos', '8')
        ->set('form.transfer_keeps_bucket', false)
        ->call('save')
        ->assertHasNoErrors();

    expect(app(SettingsService::class)->get('message_cost_coins'))->toBe(5)
        ->and(app(SettingsService::class)->get('max_photos'))->toBe(8)
        ->and(app(SettingsService::class)->get('transfer_keeps_bucket'))->toBeFalse();

    $this->assertDatabaseHas('audit_logs', ['action' => 'settings.updated']);
});

it('rejects an impossible Crush rate limit', function () {
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test('pages::admin.settings')
        ->set('form.crush_per_hour', '0')
        ->call('save')
        ->assertHasErrors(['form.crush_per_hour']);
});

it('keeps a nullable rate empty', function () {
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test('pages::admin.settings')
        ->set('form.coin_to_naira_rate', '')
        ->call('save')
        ->assertHasNoErrors();

    expect(app(SettingsService::class)->get('coin_to_naira_rate'))->toBeNull();
});

it('uses the saved app name in the manifest', function () {
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test('pages::admin.settings')
        ->set('form.app_name', 'Velvet')
        ->call('save')
        ->assertHasNoErrors();

    $this->get('/manifest.webmanifest')
        ->assertOk()
        ->assertJsonPath('name', 'Velvet');
});

it('refuses campus verification without an active domain', function () {
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test('pages::admin.settings')
        ->set('form.campus_verification_enabled', true)
        ->call('save')
        ->assertHasErrors(['form.campus_verification_enabled']);

    expect(app(SettingsService::class)->get('campus_verification_enabled'))->toBeFalse();
});
