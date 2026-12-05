<?php

namespace App\Console\Commands;

use App\Services\Legacy\LegacyDatabase;
use App\Services\Legacy\LegacySalesImporter;
use App\Services\Legacy\LegacySalesReport;
use Illuminate\Console\Command;

/**
 * MIG-01..09 (P-45): imports the legacy sales history into PAD. The given file
 * is copied to storage/app/legacy, read only, and the copy is removed at the
 * end. All or nothing; --dry-run analyses everything without writing.
 */
class ImportLegacySales extends Command
{
    protected $signature = 'buza:import-legacy-sales
        {path : Ruta de una copia de buza.db (se vuelve a copiar a storage/app/legacy y se lee en solo lectura)}
        {--dry-run : Analiza y reporta sin escribir nada}
        {--force : No pedir confirmación}';

    protected $description = 'Importa el historial de ventas del sistema anterior a la sucursal PAD';

    public function handle(LegacySalesImporter $importer): int
    {
        $path = (string) $this->argument('path');
        $dryRun = (bool) $this->option('dry-run');

        if (! $dryRun && ! $this->option('force') && ! $this->confirm("Se importarán las ventas de {$path} a la sucursal PAD. ¿Continuar?")) {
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
            $report = $importer->run($legacy, $dryRun);
        } catch (\RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        } finally {
            $legacy->close();
        }

        $this->print($report, $dryRun);

        return $report->aborted() ? self::FAILURE : self::SUCCESS;
    }

    private function print(LegacySalesReport $report, bool $dryRun): void
    {
        $this->info($dryRun ? 'Análisis (--dry-run, no se escribió nada).' : ($report->written ? 'Historial importado.' : 'No se importó nada.'));
        $this->line("Origen: {$report->sourceRows} filas, {$report->sourceSales} ventas (SHA-256 {$report->sourceSha256}).");
        $this->line(($dryRun ? 'A importar' : 'Importadas').": {$report->salesToImport} ventas, {$report->linesToImport} líneas. Ya importadas: {$report->alreadyImportedSales} ventas.");
        $this->line('Tipo: '.($report->initial ? 'importación inicial' : 'importación incremental').'.');
        $this->line("Folios conservados en la serie de PAD: {$report->keptFolios}".($report->maxKeptFolio === null ? '' : " (máximo {$report->maxKeptFolio})")
            .". Consecutivo de PAD: {$report->lastFolioBefore} → ".($report->lastFolioAfter ?? $report->lastFolioBefore).'.');
        $this->line("Extras identificados por posición: {$report->positionalExtrasLines} líneas.");

        $this->section('Folios LEG (con su original)', $report->legFolios);
        $this->section($dryRun ? 'Usuarios a crear' : 'Usuarios creados', $report->usersCreated);
        $this->section('Sin mapear', $report->unmapped, warn: true);
        $this->section('Extras sin identificar (todos los toppings como incluidos)', $report->extrasFallback, warn: true);
        $this->section('Cambios detectados (no se tocaron)', $report->changes, warn: true);
        $this->section('Errores', $report->errors, warn: true);

        $this->newLine();
        $this->line('Conciliación de lo '.($dryRun ? 'que se importaría' : 'importado').' (neto, por mes y método de pago):');
        $this->table(['Mes', 'Ventas', 'Neto', 'Efectivo', 'Tarjeta'], [
            ...array_map(fn (string $month, array $row) => [$month, $row['sales'], $row['net']->format(), $row['cash']->format(), $row['card']->format()], array_keys($report->byMonth), $report->byMonth),
            ['Total', array_sum(array_column($report->byMonth, 'sales')), $report->total('net')->format(), $report->total('cash')->format(), $report->total('card')->format()],
        ]);

        if ($report->aborted()) {
            $this->newLine();
            $this->error('Abortado: '.$report->abortReason);
        }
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
