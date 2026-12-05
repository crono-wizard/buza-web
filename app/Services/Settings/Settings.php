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

    /** TIC-01, P-18: ticket texts and optional fiscal data. */
    public const TICKET_FOOTER = 'ticket.footer';

    public const TICKET_LEGAL_TEXT = 'ticket.legal_text';

    public const TICKET_BUSINESS_NAME = 'ticket.business_name';

    public const TICKET_TAX_ID = 'ticket.tax_id';

    public const TICKET_DEFAULTS = [
        self::TICKET_FOOTER => 'Gracias por tu preferencia. Vuelve pronto.',
        self::TICKET_LEGAL_TEXT => 'Este ticket no es un comprobante fiscal',
        self::TICKET_BUSINESS_NAME => null,
        self::TICKET_TAX_ID => null,
    ];

    /** AUT-03, P-44: two-factor required for admins; off unless enabled. */
    public const SECURITY_REQUIRE_ADMIN_TWO_FACTOR = 'security.require_admin_two_factor';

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

    public function requireAdminTwoFactor(): bool
    {
        return (bool) $this->get(self::SECURITY_REQUIRE_ADMIN_TWO_FACTOR, false);
    }

    /**
     * Ticket texts by key (TICKET_*), with their defaults.
     *
     * @return array<string, ?string>
     */
    public function ticket(): array
    {
        return collect(self::TICKET_DEFAULTS)->map(fn (?string $default, string $key) => $this->get($key, $default))->all();
    }
}
