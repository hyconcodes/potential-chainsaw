<?php

use App\Models\CrushType;
use App\Models\Plan;
use App\Services\SettingsService;
use Database\Seeders\CrushTypesSeeder;
use Database\Seeders\PlansSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Support\Facades\DB;

it('seeds every known setting once and keeps later edits', function () {
    $this->seed(SettingsSeeder::class);

    $count = count(config('settings.definitions'));

    expect(DB::table('settings')->count())->toBe($count);

    app(SettingsService::class)->set('message_cost_coins', 9);

    $this->seed(SettingsSeeder::class);

    expect(DB::table('settings')->count())->toBe($count)
        ->and(app(SettingsService::class)->get('message_cost_coins'))->toBe(9);
});

it('seeds the six placeholder plans only once', function () {
    $this->seed(PlansSeeder::class);

    expect(Plan::query()->count())->toBe(6)
        ->and(Plan::query()->where('name', 'Starter')->value('one_time_only'))->toBeTrue()
        ->and(Plan::query()->where('name', 'Starter')->value('price_kobo'))->toBe(25000);

    $this->seed(PlansSeeder::class);

    expect(Plan::query()->count())->toBe(6);
});

it('seeds the placeholder Crush types only once', function () {
    $this->seed(CrushTypesSeeder::class);

    expect(CrushType::query()->count())->toBe(4)
        ->and(CrushType::query()->where('name', 'Rose')->value('price_coins'))->toBe(30)
        ->and(CrushType::query()->where('name', 'Rose')->value('recipient_coins'))->toBe(24);

    $this->seed(CrushTypesSeeder::class);

    expect(CrushType::query()->count())->toBe(4);
});
