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

it('rejects an impossible platform fee', function () {
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test('pages::admin.settings')
        ->set('form.unlock_admin_fee_percent', '150')
        ->call('save')
        ->assertHasErrors(['form.unlock_admin_fee_percent']);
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
