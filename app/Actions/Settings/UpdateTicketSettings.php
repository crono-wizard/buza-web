<?php

namespace App\Actions\Settings;

use App\Enums\ActivityAction;
use App\Services\Audit\ActivityLogger;
use App\Services\Settings\Settings;

/**
 * TIC-01, P-18: saves the texts and fiscal data of the customer ticket. An
 * empty value is stored as null: that text is left out of the ticket.
 */
class UpdateTicketSettings
{
    /** Form field => setting key. */
    public const FIELDS = [
        'footer' => Settings::TICKET_FOOTER,
        'legal_text' => Settings::TICKET_LEGAL_TEXT,
        'business_name' => Settings::TICKET_BUSINESS_NAME,
        'tax_id' => Settings::TICKET_TAX_ID,
    ];

    public function __construct(
        private Settings $settings,
        private ActivityLogger $activity,
    ) {}

    /**
     * @param  array<string, ?string>  $values  by form field
     */
    public function handle(array $values): void
    {
        $before = $this->current();

        foreach (self::FIELDS as $field => $key) {
            $value = $values[$field] ?? null;
            $this->settings->put($key, $value === null || trim($value) === '' ? null : trim($value));
        }

        $changes = $this->activity->diff($before, $this->current());

        if ($changes !== []) {
            $this->activity->log(ActivityAction::TicketSettingsUpdated, null, $changes);
        }
    }

    /**
     * @return array<string, ?string> by form field
     */
    private function current(): array
    {
        $ticket = $this->settings->ticket();

        return array_map(fn (string $key) => $ticket[$key], self::FIELDS);
    }
}
