<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class SettingsService
{
    /**
     * The resolved values for the current request.
     *
     * @var array<string, mixed>|null
     */
    private ?array $values = null;

    /**
     * All settings, merged with their configured defaults.
     *
     * @return array<string, mixed>
     */
    public function all(): array
    {
        if ($this->values !== null) {
            return $this->values;
        }

        $stored = $this->stored();
        $values = [];

        foreach (config('settings.definitions', []) as $key => $definition) {
            $values[$key] = isset($stored[$key])
                ? $this->cast($stored[$key], $definition)
                : ($definition['default'] ?? null);
        }

        return $this->values = $values;
    }

    /**
     * Read one setting with its type already applied.
     */
    public function get(string $key, mixed $default = null): mixed
    {
        $this->assertKnown($key);

        return $this->all()[$key] ?? $default;
    }

    /**
     * Persist one setting.
     */
    public function set(string $key, mixed $value): void
    {
        $this->setMany([$key => $value]);
    }

    /**
     * Persist several settings, forgetting the cache once at the end.
     *
     * @param  array<string, mixed>  $values
     */
    public function setMany(array $values): void
    {
        $rows = [];

        foreach ($values as $key => $value) {
            $this->assertKnown($key);

            $rows[] = [
                'key' => $key,
                'value' => $this->toStored($key, $value),
                'updated_at' => now(),
            ];
        }

        DB::transaction(function () use ($rows): void {
            foreach ($rows as $row) {
                DB::table('settings')->updateOrInsert(['key' => $row['key']], $row);
            }
        });

        $this->flush();

        if (array_key_exists('app_name', $values)) {
            config(['app.name' => (string) $this->get('app_name')]);
        }
    }

    /**
     * Encode a value for storage using the definition's type.
     */
    public function toStored(string $key, mixed $value): ?string
    {
        return $this->normalize($value, $this->definition($key));
    }

    /**
     * Forget the cached values so the next read hits the database.
     */
    public function flush(): void
    {
        $this->values = null;

        Cache::forget(config('settings.cache_key'));
    }

    /**
     * @return array<string, mixed>
     */
    public function definition(string $key): array
    {
        $definitions = config('settings.definitions', []);

        if (! array_key_exists($key, $definitions)) {
            throw new InvalidArgumentException("Unknown setting [{$key}].");
        }

        return $definitions[$key];
    }

    /**
     * @return array<string, string|null>
     */
    private function stored(): array
    {
        $cacheKey = config('settings.cache_key');
        $cached = Cache::get($cacheKey);

        if (is_array($cached)) {
            return $cached;
        }

        try {
            $stored = DB::table('settings')->pluck('value', 'key')->all();
        } catch (\Throwable) {
            // The table does not exist yet (fresh install or first migration).
            return [];
        }

        Cache::forever($cacheKey, $stored);

        return $stored;
    }

    private function cast(mixed $raw, array $definition): mixed
    {
        return match ($definition['type']) {
            'int' => (int) $raw,
            'float' => (float) $raw,
            'bool' => filter_var($raw, FILTER_VALIDATE_BOOL),
            default => (string) $raw,
        };
    }

    private function normalize(mixed $value, array $definition): ?string
    {
        if ($value === null || $value === '') {
            return ($definition['nullable'] ?? false) ? null : '';
        }

        return match ($definition['type']) {
            'bool' => $value ? '1' : '0',
            'int' => (string) (int) $value,
            'float' => (string) (float) $value,
            default => (string) $value,
        };
    }

    private function assertKnown(string $key): void
    {
        $this->definition($key);
    }
}
