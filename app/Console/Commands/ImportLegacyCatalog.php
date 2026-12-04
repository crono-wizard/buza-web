<?php

namespace App\Console\Commands;

use App\Services\Legacy\LegacyCatalogImporter;
use App\Services\Legacy\LegacyDatabase;
use Illuminate\Console\Command;

/**
 * Imports sizes, base prices, extra prices, toppings and products from a copy
 * of the legacy buza.db. Idempotent; replaces base prices with the legacy ones
 * (branch overrides are kept), so it asks for confirmation.
 */
class ImportLegacyCatalog extends Command
{
    protected $signature = 'buza:import-legacy-catalog
        {path : Ruta de una copia de buza.db (se vuelve a copiar a storage/app/legacy y se lee en solo lectura)}
        {--force : No pedir confirmación}';

    protected $description = 'Importa el catálogo (tamaños, precios, toppings y productos) del sistema anterior';

    public function handle(LegacyCatalogImporter $importer): int
    {
        $path = (string) $this->argument('path');

        if (! $this->option('force') && ! $this->confirm("Se importará el catálogo de {$path}. Los precios base se reemplazan por los del sistema anterior. ¿Continuar?")) {
            $this->warn('No se hizo nada.');

            return self::FAILURE;
        }

        try {
            $legacy = LegacyDatabase::open($path);
        } catch (\RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        try {
            $report = $importer->import($legacy);
        } catch (\RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        } finally {
            $legacy->close();
        }

        $this->info('Catálogo importado.');
        $this->line("Tamaños: {$report->get('sizes_created')} nuevos, {$report->get('sizes_updated')} actualizados; {$report->get('prices')} precios base.");
        $this->line('Extras: '.($report->extraPrices === [] ? 'sin cambios' : implode(', ', $report->extraPrices)).'.');
        $this->line("Toppings: {$report->get('toppings_created')} nuevos, {$report->get('toppings_updated')} actualizados.");
        $this->line("Productos: {$report->get('products_created')} nuevos, {$report->get('products_existing')} ya existían.");

        $this->section('Toppings fusionados (estaban repetidos por categoría)', $report->merged);
        $this->section('Posibles duplicados (no se fusionaron; revisar a mano)', $report->possibleDuplicates);
        $this->section('No se pudo mapear', $report->unmapped, warn: true);

        return self::SUCCESS;
    }

    /**
     * @param  list<string>  $lines
     */
    private function section(string $title, array $lines, bool $warn = false): void
    {
        $this->newLine();
        $this->line("{$title}: ".($lines === [] ? 'ninguno.' : count($lines)));

        foreach ($lines as $line) {
            $warn ? $this->warn("  - {$line}") : $this->line("  - {$line}");
        }
    }
}
