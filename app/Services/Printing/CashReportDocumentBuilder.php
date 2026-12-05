<?php

namespace App\Services\Printing;

use App\Data\CashReport;
use App\Data\TicketBlock as B;
use App\Data\TicketDocument;
use App\Services\Pricing\Money;

/**
 * A corte as a TicketDocument (TIC-05): live or closed totals, the original
 * closing against the adjustment ("Ajustado", CAJ-11) and the breakdowns.
 */
class CashReportDocumentBuilder
{
    public function build(CashReport $report): TicketDocument
    {
        $session = $report->session;
        $totals = $report->current();

        $blocks = [
            B::center('CORTE DE CAJA', true),
            B::center($session->branch->name.' - '.$session->business_date->format('d/m/Y')),
            B::center(($report->isLive() ? 'EN CURSO' : 'CERRADA').($report->adjusted ? ' - AJUSTADO' : '')),
            B::separator('='),
            B::text("Abrió: {$session->openedBy->name} {$session->opened_at->format('H:i')}"),
        ];
        if ($session->closed_at) {
            $blocks[] = B::text("Cerró: {$session->closedBy->name} {$session->closed_at->format('d/m/Y H:i')}");
        }

        $blocks[] = B::separator();
        foreach (['sales_count' => 'Ventas', 'items_count' => 'Helados', 'voided_count' => 'Anuladas'] as $key => $label) {
            $blocks[] = B::row($label, (string) $totals->count($key));
        }
        // P-47: standalone toppings apart (not ice creams nor products); older cortes have no key.
        if (($totals->summary['standalone']['count'] ?? 0) > 0) {
            $blocks[] = B::row("Toppings sueltos x{$totals->summary['standalone']['count']}", Money::display($totals->summary['standalone']['total']));
        }
        foreach (['gross_total' => 'Bruto', 'discount_total' => 'Descuentos', 'net_total' => 'Neto', 'extras_total' => 'Extras', 'cash_total' => 'Efectivo', 'card_total' => 'Tarjeta'] as $key => $label) {
            $blocks[] = B::row($label, $totals->money($key)->format(), $key === 'net_total');
        }
        $blocks[] = B::row('Ticket promedio', $totals->averageTicket()->format());

        array_push($blocks,
            B::separator(),
            B::row('Fondo', Money::display($session->opening_float)),
            B::row('Retiros', $totals->money('withdrawals_total')->format()),
            B::row('Gastos', $totals->money('expenses_total')->format()),
            B::row('Esperado', $totals->money('expected_cash')->format(), true),
        );
        if ($totals->countedCash) {
            $blocks[] = B::row('Contado', $totals->countedCash->format());
            $blocks[] = B::row('Diferencia', $totals->cashDifference->format());
        }

        if ($report->adjusted) {
            array_push($blocks,
                B::separator(),
                B::text('Original', true),
                B::row('Neto', $report->totals->money('net_total')->format()),
                B::row('Esperado', $report->totals->money('expected_cash')->format()),
                B::row('Dif. neto', $report->difference('net_total')->format()),
            );
        }

        $summary = $totals->summary;
        foreach (['categories' => 'Por categoría', 'products' => 'Productos', 'sizes' => 'Tamaños', 'modes' => 'Modalidades'] as $key => $title) {
            $blocks = [...$blocks, ...$this->section($title, $summary[$key] ?? [], fn (array $row) => B::row("{$row['name']} x{$row['count']}", Money::display($row['total'])))];
        }
        $blocks = [...$blocks, ...$this->section('Toppings', $summary['toppings'] ?? [], fn (array $row) => B::row($row['name'], "{$row['included']} incl. / {$row['extra']} extra".(($row['standalone'] ?? 0) > 0 ? " / {$row['standalone']} suelto" : '')))];
        $blocks = [...$blocks, ...$this->section('Descuentos', $summary['discounts'] ?? [], fn (array $row) => B::row("{$row['reason']} x{$row['count']}", Money::display($row['total'])))];
        $blocks = [...$blocks, ...$this->section('Movimientos', $summary['movements'] ?? [], fn (array $row) => B::row("{$row['type']}: {$row['reason']}", Money::display($row['amount'])))];
        $blocks = [...$blocks, ...$this->section('Anuladas', $summary['voided'] ?? [], fn (array $row) => B::row($row['folio'].($row['after_close'] ? ' (desp. cierre)' : ''), Money::display($row['total'])))];

        return new TicketDocument('Corte de caja', $session->branch->ticket_paper_width, $blocks);
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @return list<B>
     */
    private function section(string $title, array $rows, callable $row): array
    {
        if ($rows === []) {
            return [];
        }

        return [B::separator(), B::text($title, true), ...array_map($row, array_values($rows))];
    }
}
