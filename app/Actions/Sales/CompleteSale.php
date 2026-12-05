<?php

namespace App\Actions\Sales;

use App\Data\CalculatedLine;
use App\Data\CalculatedOrder;
use App\Data\Payment;
use App\Data\PricedLine;
use App\Data\PriceQuote;
use App\Data\SaleInput;
use App\Enums\ActivityAction;
use App\Enums\DiscountType;
use App\Enums\SaleLineKind;
use App\Enums\SaleStatus;
use App\Enums\ToppingKind;
use App\Events\SaleCompleted;
use App\Models\Branch;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\User;
use App\Services\Audit\ActivityLogger;
use App\Services\CashSessions\CurrentCashSession;
use App\Services\Pricing\DiscountCalculator;
use App\Services\Pricing\Money;
use App\Services\Sales\FolioGenerator;
use App\Services\Sales\OrderBuilder;
use App\Services\Settings\Settings;
use DateTimeInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use LogicException;

/**
 * POS-05..09: the server prices the order again from the catalog, applies the
 * discount (with the staff cap) and the payment, and in one transaction locks
 * the open session, takes the next folio and stores the sale with frozen names
 * and prices. The same idempotency key returns the sale already stored
 * (double click, retried request) instead of creating another one.
 */
class CompleteSale
{
    public function __construct(
        private OrderBuilder $builder,
        private CurrentCashSession $sessions,
        private FolioGenerator $folios,
        private Settings $settings,
        private ActivityLogger $activity,
    ) {}

    /**
     * @throws ValidationException
     */
    public function handle(User $user, Branch $branch, SaleInput $input): Sale
    {
        if ($existing = $this->replay($user, $input->idempotencyKey)) {
            return $existing;
        }

        if ($input->lines === []) {
            throw ValidationException::withMessages(['lines' => 'Agrega al menos un helado.']);
        }

        $lines = $this->builder->build($branch, $input->lines);
        $order = $this->calculate($user, $input, $lines);
        $payment = Payment::resolve($input->paymentMethod, $order->total, $input->cashAmount, $input->cardAmount, $input->cashReceived);

        try {
            $sale = DB::transaction(function () use ($user, $branch, $input, $lines, $order, $payment) {
                $session = $this->sessions->find($branch, $user, lock: true);

                if ($session === null) {
                    throw ValidationException::withMessages(['session' => 'No hay caja abierta. Ábrela para vender.']);
                }

                if ($session->isStale()) {
                    throw ValidationException::withMessages(['session' => 'La caja es de un día anterior: ciérrala antes de vender.']);
                }

                // Concurrent requests with the same key are serialized by the session lock.
                if ($existing = $this->replay($user, $input->idempotencyKey)) {
                    return $existing;
                }

                [$number, $folio] = $this->folios->nextRegular($branch);
                $now = now();

                $sale = Sale::create([
                    'branch_id' => $branch->id,
                    'cash_session_id' => $session->id,
                    'user_id' => $user->id,
                    'folio_number' => $number,
                    'folio' => $folio,
                    'business_date' => $session->business_date->toDateString(),
                    'sold_at' => $now,
                    'items_count' => $order->itemsCount(),
                    'subtotal' => $order->subtotal->toDecimal(),
                    'discount_type' => $order->discountType,
                    'discount_value' => $order->discountValue->toDecimal(),
                    'discount_total' => $order->discount->toDecimal(),
                    'discount_reason' => $order->discountType === DiscountType::None ? null : trim((string) $input->discountReason),
                    'total' => $order->total->toDecimal(),
                    'payment_method' => $payment->method,
                    'cash_amount' => $payment->cash->toDecimal(),
                    'card_amount' => $payment->card->toDecimal(),
                    'cash_received' => $payment->cashReceived?->toDecimal(),
                    'status' => SaleStatus::Completed,
                    'idempotency_key' => $input->idempotencyKey,
                ]);

                foreach ($order->lines as $index => $calculated) {
                    $this->storeLine($sale, $index + 1, $lines[$index], $calculated, $now);
                }

                $this->record($user, $sale);

                return $sale;
            });
        } catch (UniqueConstraintViolationException $exception) {
            // The same key stored by a request that did not wait on the same session.
            return $this->replay($user, $input->idempotencyKey) ?? throw $exception;
        }

        if ($sale->wasRecentlyCreated) {
            SaleCompleted::dispatch($sale);
        }

        return $sale;
    }

    /**
     * @param  list<PricedLine>  $lines
     *
     * @throws ValidationException
     */
    private function calculate(User $user, SaleInput $input, array $lines): CalculatedOrder
    {
        $hasDiscount = $input->discountType !== DiscountType::None;

        if ($hasDiscount && trim((string) $input->discountReason) === '') {
            throw ValidationException::withMessages(['discount_reason' => 'Escribe el motivo del descuento.']);
        }

        try {
            $order = CalculatedOrder::calculate(array_map(fn (PricedLine $line) => $line->quote, $lines), $input->discountType, $input->discountValue);
        } catch (InvalidArgumentException $exception) {
            throw ValidationException::withMessages(['discount_value' => $exception->getMessage()]);
        }

        $cap = $this->settings->discountMaxPercent();

        if ($hasDiscount && ! $user->isAdmin() && $cap !== null && $order->discount->compare(DiscountCalculator::cap($order->subtotal, $cap)) > 0) {
            throw ValidationException::withMessages(['discount_value' => "El descuento máximo permitido es {$cap} % del subtotal (".DiscountCalculator::cap($order->subtotal, $cap)->format().').']);
        }

        return $order;
    }

    private function storeLine(Sale $sale, int $number, PricedLine $line, CalculatedLine $calculated, DateTimeInterface $now): void
    {
        $item = SaleItem::create([
            'sale_id' => $sale->id,
            'branch_id' => $sale->branch_id,
            'line_number' => $number,
            'kind' => $line->kind(),
            // P-47: a standalone topping has no product nor product category; its frozen names are the topping's and "Toppings sueltos".
            'category_id' => $line->category?->id,
            'category_name' => $line->category?->name ?? SaleItem::STANDALONE_CATEGORY_NAME,
            'product_id' => $line->product?->id,
            'product_name' => $line->product?->name ?? $line->standalone['topping']->name,
            'size_id' => $line->size?->id,
            'size_name' => $line->size?->name,
            'topping_mode' => $line->quote instanceof PriceQuote ? $line->quote->mode : null,
            'included_toppings' => $line->quote instanceof PriceQuote ? $line->quote->includedToppings : 0,
            'quantity' => $calculated->quantity,
            'unit_price' => $line->quote->unitPrice->toDecimal(),
            'extras_total' => $line->quote->extrasTotal->toDecimal(),
            'subtotal' => $calculated->subtotal->toDecimal(),
            'discount_amount' => $calculated->discount->toDecimal(),
            'total' => $calculated->total()->toDecimal(),
            'note' => $line->note,
            'created_at' => $now,
        ]);

        $rows = [];

        foreach ([[ToppingKind::Included, $line->included], [ToppingKind::Extra, $line->extras]] as [$kind, $toppings]) {
            foreach ($toppings as $chosen) {
                $rows[] = [
                    'sale_item_id' => $item->id,
                    'topping_id' => $chosen['topping']->id,
                    'topping_name' => $chosen['topping']->name,
                    'topping_category_id' => $chosen['category']->id,
                    'kind' => $kind->value,
                    'unit_price' => $kind === ToppingKind::Extra && $line->quote instanceof PriceQuote ? $line->quote->extraPrices[$chosen['category']->code]->toDecimal() : '0.00',
                    'created_at' => $now,
                ];
            }
        }

        if ($line->standalone !== null) {
            $rows[] = [
                'sale_item_id' => $item->id,
                'topping_id' => $line->standalone['topping']->id,
                'topping_name' => $line->standalone['topping']->name,
                'topping_category_id' => $line->standalone['category']->id,
                'kind' => ToppingKind::Standalone->value,
                'unit_price' => $line->quote->unitPrice->toDecimal(),
                'created_at' => $now,
            ];
        }

        $this->ensureOneStandalone($line, $rows);

        if ($rows !== []) {
            $item->toppings()->insert($rows);
        }
    }

    /**
     * P-47 (spans two tables, so not a CHECK): a standalone topping line has
     * exactly one "standalone" child and no other toppings; any other line has
     * none. A violation is a bug: the whole sale is rolled back.
     *
     * @param  list<array<string, mixed>>  $rows
     */
    private function ensureOneStandalone(PricedLine $line, array $rows): void
    {
        $standalone = count(array_filter($rows, fn (array $row) => $row['kind'] === ToppingKind::Standalone->value));
        $valid = $line->kind() === SaleLineKind::Topping ? $standalone === 1 && count($rows) === 1 : $standalone === 0;

        if (! $valid) {
            throw new LogicException('Una línea de topping suelto lleva exactamente un topping "standalone", y ninguna otra línea lo lleva.');
        }
    }

    /** BIT-01: the sale and, if any, its discount (only when it is created, not on a replay). */
    private function record(User $user, Sale $sale): void
    {
        $this->activity->log(ActivityAction::SaleCompleted, $sale, [
            'folio' => $sale->folio,
            'items_count' => $sale->items_count,
            'total' => Money::of($sale->total)->toDecimal(),
            'payment_method' => $sale->payment_method->value,
            'cash_amount' => Money::of($sale->cash_amount)->toDecimal(),
            'card_amount' => Money::of($sale->card_amount)->toDecimal(),
        ], $user);

        if ($sale->discount_type !== DiscountType::None) {
            $this->activity->log(ActivityAction::SaleDiscountApplied, $sale, [
                'folio' => $sale->folio,
                'discount_type' => $sale->discount_type->value,
                'discount_value' => Money::of($sale->discount_value)->toDecimal(),
                'discount_total' => Money::of($sale->discount_total)->toDecimal(),
                'subtotal' => Money::of($sale->subtotal)->toDecimal(),
                'reason' => $sale->discount_reason,
            ], $user);
        }
    }

    /** The sale already stored with this key, only for the same user. */
    private function replay(User $user, string $key): ?Sale
    {
        $sale = Sale::acrossBranches()->where('idempotency_key', $key)->first();

        if ($sale !== null && $sale->user_id !== $user->id) {
            throw ValidationException::withMessages(['idempotency_key' => 'La orden no es válida. Recarga la página.']);
        }

        return $sale;
    }
}
