<?php

namespace App\Services\Sales;

use App\Data\FixedQuote;
use App\Data\PricedLine;
use App\Enums\SaleLineKind;
use App\Enums\ToppingMode;
use App\Models\Branch;
use App\Models\Product;
use App\Models\Size;
use App\Models\Topping;
use App\Models\ToppingCategory;
use App\Services\Pricing\Money;
use App\Services\Pricing\PriceResolver;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * POS-02, POS-07, POS-12: turns the lines sent by the POS (ids only) into
 * priced lines of the branch, checking them against the catalog.
 *
 * Every line: active product of an active category, sold in the branch
 * (CAT-09). Ice cream: product of Helados, active size sold in the branch,
 * toppings of the categories of the mode, no more included toppings than the
 * price allows, one topping per charged extra (P-12), at most MAX_EXTRAS per
 * category. Fixed-price product (kind "fixed"): a price in the branch (P-42)
 * and a quantity from 1 to MAX_QUANTITY. Standalone topping (kind "topping",
 * P-47): an active topping of the given category, whose effective extra price
 * in the branch is above $0, and a quantity from 1 to MAX_QUANTITY; no
 * product. Errors are keyed lines.N.field.
 */
class OrderBuilder
{
    public const MAX_EXTRAS = 10;

    public const MAX_QUANTITY = 99;

    public function __construct(private PriceResolver $prices) {}

    /**
     * @param  list<array{kind?: string, product_id?: int, topping_id?: int, category?: string, size_id?: ?int, topping_mode?: ?string, quantity?: int, included?: list<int>, extras?: list<array{topping_id: int, category: string}>, note?: ?string}>  $lines
     * @return list<PricedLine>
     *
     * @throws ValidationException
     */
    public function build(Branch $branch, array $lines): array
    {
        $products = Product::active()->availableIn($branch)
            ->whereHas('category', fn ($category) => $category->where('is_active', true))
            ->with('category')->whereKey(array_filter(array_column($lines, 'product_id')))->get()->keyBy('id');
        $sizes = Size::active()->availableIn($branch)->whereKey(array_filter(array_column($lines, 'size_id')))->get()->keyBy('id');
        $fixedPrices = $this->prices->productPrices($branch, $products->filter(fn (Product $product) => ! $product->category->isIceCream()));
        $toppingIds = collect($lines)->flatMap(fn (array $line) => [
            ...($line['included'] ?? []),
            ...array_column($line['extras'] ?? [], 'topping_id'),
            ...(isset($line['topping_id']) ? [$line['topping_id']] : []),
        ])->unique()->values();
        $toppings = Topping::active()->with('categories')->whereKey($toppingIds)->get()->keyBy('id');
        $categories = ToppingCategory::all()->keyBy('code');

        $errors = [];
        $priced = [];
        $extraPrices = null;

        foreach ($lines as $index => $line) {
            $kind = SaleLineKind::tryFrom((string) ($line['kind'] ?? '')) ?? SaleLineKind::IceCream;
            $result = match ($kind) {
                SaleLineKind::Fixed => $this->fixedLine($line, $products, $fixedPrices),
                SaleLineKind::Topping => $this->toppingLine($line, $toppings, $categories, $extraPrices ??= $this->prices->extraPrices($branch)),
                SaleLineKind::IceCream => $this->line($branch, $line, $products, $sizes, $toppings, $categories),
            };

            if (is_array($result)) {
                $errors["lines.{$index}.".$result[0]] = $result[1];
            } else {
                $priced[] = $result;
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $priced;
    }

    /**
     * @param  array<int, ?Money>  $prices  effective price by product id
     * @return PricedLine|array{0: string, 1: string} the line, or [field, message]
     */
    private function fixedLine(array $line, Collection $products, array $prices): PricedLine|array
    {
        $product = $products->get($line['product_id']);
        $quantity = $line['quantity'] ?? 1;

        if ($product === null || $product->category->isIceCream()) {
            return ['product_id', 'El producto ya no está disponible en esta sucursal.'];
        }

        if (($prices[$product->id] ?? null) === null) {
            return ['product_id', "{$product->name} no tiene precio en esta sucursal: no se puede vender."];
        }

        if (! is_int($quantity) || $quantity < 1 || $quantity > self::MAX_QUANTITY) {
            return ['quantity', 'La cantidad debe ser de 1 a '.self::MAX_QUANTITY.'.'];
        }

        $note = trim((string) ($line['note'] ?? ''));

        return new PricedLine($product, $product->category, null, new FixedQuote($prices[$product->id], $quantity), [], [], $note === '' ? null : $note);
    }

    /**
     * P-47: a standalone topping, charged at the effective extra price of the
     * category it is sold in (a topping of both categories is charged in the
     * one sent). A $0 extra price means it is not sold standalone there.
     *
     * @param  array<string, Money>  $extraPrices  by category code
     * @return PricedLine|array{0: string, 1: string} the line, or [field, message]
     */
    private function toppingLine(array $line, Collection $toppings, Collection $categories, array $extraPrices): PricedLine|array
    {
        $topping = $toppings->get($line['topping_id'] ?? null);
        $category = $categories->get($line['category'] ?? null);
        $quantity = $line['quantity'] ?? 1;

        if ($category === null) {
            return ['category', 'La categoría del topping no es válida.'];
        }

        if ($topping === null || ! $topping->categories->contains('code', $category->code)) {
            return ['topping_id', 'El topping ya no está disponible en esa categoría.'];
        }

        $price = $extraPrices[$category->code] ?? Money::zero();

        if (! $price->isPositive()) {
            return ['category', "{$category->name} no tiene precio de extra en esta sucursal: {$topping->name} no se vende suelto."];
        }

        if (! is_int($quantity) || $quantity < 1 || $quantity > self::MAX_QUANTITY) {
            return ['quantity', 'La cantidad debe ser de 1 a '.self::MAX_QUANTITY.'.'];
        }

        $note = trim((string) ($line['note'] ?? ''));

        return new PricedLine(
            product: null,
            category: null,
            size: null,
            quote: new FixedQuote($price, $quantity, SaleLineKind::Topping),
            included: [],
            extras: [],
            note: $note === '' ? null : $note,
            standalone: ['topping' => $topping, 'category' => $category],
        );
    }

    /**
     * @return PricedLine|array{0: string, 1: string} the line, or [field, message]
     */
    private function line(Branch $branch, array $line, Collection $products, Collection $sizes, Collection $toppings, Collection $categories): PricedLine|array
    {
        $product = $products->get($line['product_id']);
        $size = $sizes->get($line['size_id'] ?? null);
        $mode = ToppingMode::tryFrom((string) ($line['topping_mode'] ?? ''));
        $included = array_values($line['included'] ?? []);
        $extras = array_values($line['extras'] ?? []);

        if ($product === null || ! $product->category->isIceCream()) {
            return ['product_id', 'El producto ya no está disponible.'];
        }

        if ($size === null) {
            return ['size_id', 'El tamaño ya no está disponible.'];
        }

        if ($mode === null) {
            return ['topping_mode', 'La modalidad no es válida.'];
        }

        if (! $mode->allowsToppings() && ($included !== [] || $extras !== [])) {
            return ['topping_mode', 'Sin toppings no lleva toppings ni extras.'];
        }

        $allowed = $mode->categoryCodes();
        $chosen = [];

        if (count($included) !== count(array_unique($included))) {
            return ['included', 'Un topping incluido está repetido.'];
        }

        foreach ($included as $toppingId) {
            $topping = $toppings->get($toppingId);
            // The first category of the mode the topping belongs to (Mixto: Endulzados first).
            $code = $topping ? collect($allowed)->first(fn (string $code) => $topping->categories->contains('code', $code)) : null;

            if ($code === null) {
                return ['included', 'Un topping elegido no está disponible para esta modalidad.'];
            }

            $chosen[] = ['topping' => $topping, 'category' => $categories[$code]];
        }

        $charged = [];
        $counts = [];

        foreach ($extras as $extra) {
            $topping = $toppings->get($extra['topping_id'] ?? null);
            $code = $extra['category'] ?? null;

            if (! in_array($code, $mode->extraCategoryCodes(), true)) {
                return ['extras', 'Esta modalidad no admite extras de esa categoría.'];
            }

            if ($topping === null || ! $topping->categories->contains('code', $code)) {
                return ['extras', 'Cada extra necesita un topping disponible de su categoría.'];
            }

            $counts[$code] = ($counts[$code] ?? 0) + 1;

            if ($counts[$code] > self::MAX_EXTRAS) {
                return ['extras', 'Máximo '.self::MAX_EXTRAS.' extras por categoría.'];
            }

            $charged[] = ['topping' => $topping, 'category' => $categories[$code]];
        }

        try {
            $quote = $this->prices->quote($branch, $size, $mode, $counts);
        } catch (ModelNotFoundException) {
            return ['size_id', 'Este tamaño no tiene precio para la modalidad elegida.'];
        }

        if (count($chosen) > $quote->includedToppings) {
            return ['included', "Esta combinación incluye hasta {$quote->includedToppings} toppings."];
        }

        $note = trim((string) ($line['note'] ?? ''));

        return new PricedLine($product, $product->category, $size, $quote, $chosen, $charged, $note === '' ? null : $note);
    }
}
