<?php

namespace App\Services\Settings;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;

/**
 * Key/value settings with cache (docs/modelo-datos.md §3.4). Unknown keys give
 * their default.
 */
class Settings
{
    /** POS-05: staff discount cap as a % of the subtotal; null = no cap. */
    public const POS_DISCOUNT_MAX_PERCENT = 'pos.discount_max_percent';

    private const CACHE_KEY = 'settings.all';

    public function get(string $key, mixed $default = null): mixed
    {
        $all = Cache::rememberForever(self::CACHE_KEY, fn () => Setting::pluck('value', 'key')->all());

        return array_key_exists($key, $all) ? $all[$key] : $default;
    }

    public function put(string $key, mixed $value): void
    {
        Setting::updateOrCreate(['key' => $key], ['value' => $value]);
        Cache::forget(self::CACHE_KEY);
    }

    public function discountMaxPercent(): ?int
    {
        $value = $this->get(self::POS_DISCOUNT_MAX_PERCENT);

        return $value === null ? null : (int) $value;
    }
}
