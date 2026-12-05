<?php

namespace App\Services\Printing;

use App\Data\TicketBlock as B;
use App\Data\TicketDocument;
use App\Enums\DiscountType;
use App\Enums\PaymentMethod;
use App\Enums\ToppingKind;
use App\Models\Branch;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SaleItemTopping;
use App\Services\Pricing\Money;
use App\Services\Settings\Settings;

/**
 * A sale as a TicketDocument (TIC-01..03): the customer ticket (also the
 * reprint, with "REIMPRESIÓN") and the condensed copia de caja of the legacy.
 * Texts and fiscal data come from settings (P-18).
 */
class TicketDocumentBuilder
{
    public function __construct(private readonly Settings $settings) {}

    public function customer(Sale $sale, bool $reprint = false): TicketDocument
    {
        $sale->loadMissing(['items.toppings.category', 'user', 'branch']);
        $ticket = $this->settings->ticket();

        $blocks = [B::logo(), B::center('BUZA', true), ...$this->branchHeader($sale->branch)];
        if ($ticket[Settings::TICKET_BUSINESS_NAME]) {
            $blocks[] = B::center($ticket[Settings::TICKET_BUSINESS_NAME]);
        }
        if ($ticket[Settings::TICKET_TAX_ID]) {
            $blocks[] = B::center('RFC: '.$ticket[Settings::TICKET_TAX_ID]);
        }
        if ($reprint) {
            $blocks[] = B::center('** REIMPRESIÓN **', true);
        }
        array_push($blocks, ...$this->voidedLegend($sale));

        array_push($blocks,
            B::separator('='),
            B::text('Folio: '.$sale->folio, true),
            B::row('Fecha: '.$sale->sold_at->format('d/m/Y'), $sale->sold_at->format('H:i')),
            B::text('Atendió: '.$sale->user->name),
            B::separator('='),
        );

        foreach ($sale->items as $index => $item) {
            if ($index > 0) {
                $blocks[] = B::separator();
            }
            array_push($blocks, ...$this->itemBlocks($item, $index + 1));
        }

        $blocks = [...$blocks, B::separator('='), ...$this->totals($sale, withReason: false), ...$this->payment($sale), B::separator('=')];

        if ($ticket[Settings::TICKET_FOOTER]) {
            $blocks[] = B::center($ticket[Settings::TICKET_FOOTER]);
        }
        if ($ticket[Settings::TICKET_LEGAL_TEXT]) {
            $blocks[] = B::center($ticket[Settings::TICKET_LEGAL_TEXT]);
        }

        return new TicketDocument("Ticket {$sale->folio}", $sale->branch->ticket_paper_width, $blocks);
    }

    /** TIC-02: condensed copy for the cash drawer, without logo (legacy format). */
    public function cashCopy(Sale $sale): TicketDocument
    {
        $sale->loadMissing(['items.toppings.category', 'user', 'branch']);

        $blocks = [B::row('CAJA  '.$sale->folio, $sale->sold_at->format('H:i'), true), ...$this->voidedLegend($sale), B::separator()];

        // Ice creams by size and product, fixed products and standalone toppings (P-47) each apart.
        foreach ($sale->items->groupBy(fn (SaleItem $item) => match (true) {
            $item->isIceCream() => "{$item->size_name} {$item->product_name}",
            $item->isTopping() => $item->standaloneLabel(),
            default => $item->product_name,
        }) as $name => $items) {
            $blocks[] = B::text($items->sum('quantity')."x {$name}");
        }

        // Toppings of the ice creams only: a standalone topping is its own line above.
        $toppings = $sale->items->flatMap->toppings->where('kind', '!==', ToppingKind::Standalone);
        if ($toppings->isNotEmpty()) {
            $blocks[] = B::text('Toppings: '.$toppings->count());
        }
        $extras = $toppings->where('kind', ToppingKind::Extra)->groupBy(fn (SaleItemTopping $topping) => $topping->category->name);
        if ($extras->isNotEmpty()) {
            $blocks[] = B::text($extras->map(fn ($group, string $category) => "+{$category}: {$group->count()}")->join('  '));
        }

        $notes = $sale->items->pluck('note')->filter();
        if ($notes->isNotEmpty()) {
            $blocks[] = B::text('Nota: '.$notes->join(' / '));
        }

        $blocks = [...$blocks, B::separator(), ...$this->payment($sale), ...$this->totals($sale, withReason: true), B::text('Atendió: '.$sale->user->name)];

        return new TicketDocument("Copia de caja {$sale->folio}", $sale->branch->ticket_paper_width, $blocks);
    }

    /** /impresion/prueba: accents, full width and logo, to check the printer setup. */
    public function testPage(int $paperWidth): TicketDocument
    {
        $document = new TicketDocument('Página de prueba', $paperWidth, []);
        $columns = $document->columns();

        return new TicketDocument($document->title, $paperWidth, [
            B::logo(),
            B::center('PÁGINA DE PRUEBA', true),
            B::center("Papel {$paperWidth} mm - {$columns} columnas"),
            B::separator('='),
            B::text('Minúsculas: á é í ó ú ñ ü'),
            B::text('Mayúsculas: Á É Í Ó Ú Ñ Ü'),
            B::text('Signos: ¿Listo? ¡Sí! $ # %'),
            B::separator(),
            B::text(substr(str_repeat('1234567890', 5), 0, $columns)),
            B::row('Izquierda', 'Derecha'),
            B::row('TOTAL', Money::of('1085')->format(), true),
            B::separator('='),
            B::center('Si todo se ve bien, la impresora está lista.'),
        ]);
    }

    /**
     * @return list<B>
     */
    private function branchHeader(Branch $branch): array
    {
        return array_values(array_filter([
            B::center($branch->name),
            $branch->address ? B::center($branch->address) : null,
            $branch->phone ? B::center('Tel. '.$branch->phone) : null,
        ]));
    }

    /**
     * @return list<B>
     */
    private function voidedLegend(Sale $sale): array
    {
        return $sale->isVoided() ? [B::center('** ANULADA **', true)] : [];
    }

    /**
     * @return list<B>
     */
    private function itemBlocks(SaleItem $item, int $number): array
    {
        if ($item->isFixed()) {
            return $this->quantityItemBlocks($item, $number, $item->product_name);
        }
        if ($item->isTopping()) {
            return $this->quantityItemBlocks($item, $number, $item->standaloneLabel());
        }

        $quantity = $item->quantity > 1 ? "{$item->quantity}x " : '';
        $mode = 'Toppings: '.$item->topping_mode->label().($item->topping_mode->allowsToppings() ? " ({$item->included_toppings} incl.)" : '');
        $blocks = [B::text("{$number}. {$quantity}{$item->product_name} {$item->size_name}", true), B::text("   {$mode}")];

        foreach ($item->toppings->where('kind', ToppingKind::Included) as $topping) {
            $blocks[] = B::text("   . {$topping->topping_name}");
        }
        foreach ($item->toppings->where('kind', ToppingKind::Extra) as $topping) {
            $blocks[] = B::row("   + {$topping->topping_name} (extra)", Money::display($topping->unit_price));
        }
        if ($item->note) {
            $blocks[] = B::text("   Nota: {$item->note}");
        }
        $blocks[] = B::row('   Subtotal', Money::display($item->subtotal));

        return $blocks;
    }

    /**
     * A line sold by quantity: a fixed-price product (P-42, "2 x Brownie") or a
     * standalone topping (P-47, "2 x Kiwi (extra endulzado)"), with the line
     * total, and the unit price below when there is more than one piece.
     *
     * @return list<B>
     */
    private function quantityItemBlocks(SaleItem $item, int $number, string $name): array
    {
        $blocks = [B::row("{$number}. {$item->quantity} x {$name}", Money::display($item->subtotal), true)];

        if ($item->quantity > 1) {
            $blocks[] = B::text('   '.Money::display($item->unit_price).' c/u');
        }
        if ($item->note) {
            $blocks[] = B::text("   Nota: {$item->note}");
        }

        return $blocks;
    }

    /**
     * @return list<B>
     */
    private function totals(Sale $sale, bool $withReason): array
    {
        if ($sale->discount_type === DiscountType::None) {
            return [B::row('TOTAL', Money::display($sale->total), true)];
        }

        $label = $sale->discount_type === DiscountType::Percent
            ? 'Descuento ('.rtrim(rtrim((string) $sale->discount_value, '0'), '.').' %)'
            : 'Descuento';

        return array_values(array_filter([
            B::row('Subtotal', Money::display($sale->subtotal)),
            B::row($label, Money::of($sale->discount_total)->times(-1)->format()),
            $withReason && $sale->discount_reason ? B::text('Motivo: '.$sale->discount_reason) : null,
            B::row('TOTAL', Money::display($sale->total), true),
        ]));
    }

    /**
     * @return list<B>
     */
    private function payment(Sale $sale): array
    {
        $blocks = [B::text('Pago: '.$sale->payment_method->label())];

        if ($sale->payment_method === PaymentMethod::Mixed) {
            $blocks[] = B::row('  Efectivo', Money::display($sale->cash_amount));
            $blocks[] = B::row('  Tarjeta', Money::display($sale->card_amount));
        }
        if ($sale->cash_received !== null) {
            $blocks[] = B::row('  Recibido', Money::display($sale->cash_received));
            $blocks[] = B::row('  Cambio', $sale->change()->format());
        }

        return $blocks;
    }
}
