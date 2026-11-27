<?php

namespace Database\Seeders;

use App\Services\SettingsService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class SettingsSeeder extends Seeder
{
    /**
     * Seed every known setting once. Existing values are left untouched so
     * re-seeding never overwrites an admin edit.
     */
    public function run(): void
    {
        $settings = app(SettingsService::class);
        $rows = [];

        foreach (config('settings.definitions') as $key => $definition) {
            $rows[] = [
                'key' => $key,
                'value' => $settings->toStored($key, $definition['default'] ?? null),
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }

        DB::table('settings')->insertOrIgnore($rows);

        $settings->flush();
    }
}
