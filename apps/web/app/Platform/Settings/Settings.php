<?php

namespace App\Platform\Settings;

use Illuminate\Support\Facades\Cache;

/** What one customer chose. Never for keys or passwords: those belong to the integrations. */
class Settings
{
    private const CACHE = 'tshala.settings';

    /** @var array<string, mixed>|null */
    private ?array $all = null;

    public function get(string $key, mixed $default = null): mixed
    {
        // Read on every page, so it comes from the cache. The short life is a safety net.
        $this->all ??= Cache::remember(self::CACHE, 300, fn () => Setting::all()->pluck('value', 'key')->all());

        return $this->all[$key] ?? $default;
    }

    public function put(string $key, mixed $value): void
    {
        Setting::updateOrCreate(['key' => $key], ['value' => $value]);
        Cache::forget(self::CACHE);
        $this->all = null;
    }
}
