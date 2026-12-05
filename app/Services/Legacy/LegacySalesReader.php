<?php

namespace App\Services\Legacy;

use Carbon\CarbonImmutable;

/**
 * Reads the legacy `ventas` table (one row per line) and checks every row
 * before anything is planned. A row that cannot be read as recorded (date,
 * time, amounts, payment) is an error: the import aborts, it never guesses.
 */
class LegacySalesReader
{
    private const COLUMNS = [
        'id', 'id_ext', 'folio', 'linea', 'tipo', 'tam', 'tipo_top', 'qty_top', 'qty_extra_dul', 'qty_extra_san',
        'extra_monto', 'total', 'nota', 'toppings', 'hora', 'fecha', 'vendor', 'pago', 'pago_efectivo', 'pago_tarjeta',
        'descuento_tipo', 'descuento_valor', 'descuento_monto',
    ];

    /** Source columns whose change is reported on a later run (id is SQLite's, not the legacy data). */
    private const CHECKSUM_COLUMNS = [
        'id_ext', 'folio', 'linea', 'tipo', 'tam', 'tipo_top', 'qty_top', 'qty_extra_dul', 'qty_extra_san', 'extra_monto',
        'total', 'nota', 'toppings', 'hora', 'fecha', 'vendor', 'pago', 'pago_efectivo', 'pago_tarjeta',
        'descuento_tipo', 'descuento_valor', 'descuento_monto',
    ];

    private const MONEY_COLUMNS = ['extra_monto', 'total', 'pago_efectivo', 'pago_tarjeta', 'descuento_valor', 'descuento_monto'];

    /**
     * @return array{rows: list<array<string, mixed>>, errors: list<string>}
     */
    public function read(LegacyDatabase $legacy): array
    {
        if (! $legacy->hasTable('ventas')) {
            throw new \RuntimeException('No es una base del sistema anterior: falta la tabla ventas.');
        }

        $present = array_column($legacy->rows('PRAGMA table_info(ventas)'), 'name');
        $missing = array_values(array_diff(self::COLUMNS, $present));

        if ($missing !== []) {
            throw new \RuntimeException('La tabla ventas no tiene las columnas '.implode(', ', $missing).'.');
        }

        $rows = [];
        $errors = [];
        $seen = [];

        foreach ($legacy->rows('SELECT '.implode(', ', self::COLUMNS).' FROM ventas ORDER BY id') as $source) {
            $id = trim((string) $source['id_ext']);
            $label = $id === '' ? "fila {$source['id']}" : $id;
            $rowErrors = [];

            if ($id === '') {
                $rowErrors[] = 'sin id_ext';
            } elseif (isset($seen[$id])) {
                $rowErrors[] = 'id_ext repetido';
            }

            $seen[$id] = true;
            $money = [];

            foreach (self::MONEY_COLUMNS as $column) {
                $money[$column] = LegacyDatabase::money($source[$column] ?? 0);

                if ($money[$column] === null) {
                    $rowErrors[] = "{$column} no es un importe válido (".var_export($source[$column], true).')';
                }
            }

            $soldAt = self::soldAt((string) $source['fecha'], (string) $source['hora']);

            if ($soldAt === null) {
                $rowErrors[] = "fecha u hora no válidas ({$source['fecha']} {$source['hora']})";
            }

            if ($rowErrors === []) {
                $gross = $money['total']->plus($money['descuento_monto']);

                if (! $money['pago_efectivo']->plus($money['pago_tarjeta'])->equals($money['total'])) {
                    $rowErrors[] = 'efectivo + tarjeta no es igual al total';
                }

                if ($gross->minus($money['extra_monto'])->isNegative()) {
                    $rowErrors[] = 'los extras pasan del importe de la línea';
                }
            }

            if ($rowErrors !== []) {
                $errors[] = "{$label}: ".implode('; ', $rowErrors).'.';

                continue;
            }

            $rows[] = [
                'id' => (int) $source['id'],
                'id_ext' => $id,
                'folio' => trim((string) $source['folio']),
                'linea' => (int) $source['linea'],
                'tipo' => LegacyName::clean((string) $source['tipo']),
                'tam' => LegacyName::clean((string) $source['tam']),
                'tipo_top' => LegacyName::normalize((string) $source['tipo_top']),
                'qty_top' => max(0, (int) $source['qty_top']),
                'qty_extra_dul' => max(0, (int) $source['qty_extra_dul']),
                'qty_extra_san' => max(0, (int) $source['qty_extra_san']),
                'toppings' => self::toppingNames((string) $source['toppings']),
                'nota' => trim((string) $source['nota']) === '' ? null : trim((string) $source['nota']),
                'fecha' => (string) $source['fecha'],
                'hora' => (string) $source['hora'],
                'sold_at' => $soldAt,
                'vendor' => LegacyName::clean((string) $source['vendor']),
                'pago' => LegacyName::normalize((string) $source['pago']),
                'descuento_tipo' => LegacyName::normalize((string) $source['descuento_tipo']),
                ...$money,
                'checksum' => hash('sha256', json_encode(array_map(
                    fn (string $column) => $source[$column] === null ? null : (string) $source[$column],
                    self::CHECKSUM_COLUMNS,
                ))),
            ];
        }

        return ['rows' => $rows, 'errors' => $errors];
    }

    /**
     * "2026-03-24" + "05:10 p.m." in the app timezone (America/Mexico_City),
     * stored like the sold_at of a new sale. Null if either is not valid.
     */
    public static function soldAt(string $date, string $time): ?CarbonImmutable
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || ! preg_match('/^(\d{1,2}):(\d{2})\s*([ap])\.?\s*m\.?$/i', trim($time), $parts)) {
            return null;
        }

        [, $hour, $minute, $meridiem] = $parts;
        $hour = (int) $hour;

        if ($hour < 1 || $hour > 12 || (int) $minute > 59) {
            return null;
        }

        $hour = $hour % 12 + (strtolower($meridiem) === 'p' ? 12 : 0);
        $parsed = CarbonImmutable::createFromFormat('!Y-m-d H:i', sprintf('%s %02d:%s', $date, $hour, $minute), config('app.timezone'));

        return $parsed !== false && $parsed->toDateString() === $date ? $parsed : null;
    }

    /**
     * @return list<string>
     */
    private static function toppingNames(string $toppings): array
    {
        return array_values(array_filter(array_map(LegacyName::clean(...), explode(',', $toppings)), fn (string $name) => $name !== ''));
    }

    /** Shown in the report: "2026-03-24 05:10 p.m. · zaid · folio 001". */
    public static function describe(array $row): string
    {
        return "{$row['fecha']} {$row['hora']} · ".($row['vendor'] === '' ? 'sin vendedor' : $row['vendor'])." · folio {$row['folio']}";
    }
}
