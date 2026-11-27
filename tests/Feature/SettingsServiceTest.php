<?php

use App\Services\SettingsService;

it('falls back to configured defaults before any values are stored', function () {
    $settings = app(SettingsService::class);

    expect($settings->get('app_name'))->toBe(config('app.name'))
        ->and($settings->get('message_cost_coins'))->toBe(3)
        ->and($settings->get('withdraw_enabled'))->toBeFalse()
        ->and($settings->get('transfer_keeps_bucket'))->toBeTrue()
        ->and($settings->get('transfer_daily_limit'))->toBeNull()
        ->and($settings->get('coin_to_naira_rate'))->toBeNull()
        ->and($settings->get('grid_page_size'))->toBe(18);
});

it('persists typed values and rehydrates them from the database', function () {
    $settings = app(SettingsService::class);

    $settings->setMany([
        'message_cost_coins' => '7',
        'withdraw_enabled' => true,
        'transfer_daily_limit' => '10',
        'coin_to_naira_rate' => '1.25',
    ]);

    $this->assertDatabaseHas('settings', ['key' => 'message_cost_coins', 'value' => '7']);
    $this->assertDatabaseHas('settings', ['key' => 'withdraw_enabled', 'value' => '1']);

    $settings->flush();

    expect($settings->get('message_cost_coins'))->toBe(7)
        ->and($settings->get('withdraw_enabled'))->toBeTrue()
        ->and($settings->get('transfer_daily_limit'))->toBe(10)
        ->and($settings->get('coin_to_naira_rate'))->toBe(1.25);
});

it('stores an empty nullable value as null', function () {
    $settings = app(SettingsService::class);

    $settings->set('transfer_daily_limit', null);
    $settings->set('coin_to_naira_rate', null);

    $settings->flush();

    expect($settings->get('transfer_daily_limit'))->toBeNull()
        ->and($settings->get('coin_to_naira_rate'))->toBeNull();

    $this->assertDatabaseHas('settings', ['key' => 'transfer_daily_limit', 'value' => null]);
});

it('updates the live app name when it is changed', function () {
    app(SettingsService::class)->set('app_name', 'Velvet');

    expect(app(SettingsService::class)->get('app_name'))->toBe('Velvet')
        ->and(config('app.name'))->toBe('Velvet');
});

it('rejects unknown setting keys', function () {
    expect(fn () => app(SettingsService::class)->get('not_a_real_setting'))
        ->toThrow(InvalidArgumentException::class);
});
