<?php

namespace App\Services\Sales;

use App\Data\PricedLine;
use App\Enums\ToppingMode;
use App\Models\Branch;
use App\Models\Product;
use App\Models\Size;
use App\Models\Topping;
use App\Models\ToppingCategory;
use App\Services\Pricing\PriceResolver;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * POS-02, POS-07: turns the lines sent by the POS (ids only) into priced lines
 * of the branch, checking them against the catalog: active product, size and
 * toppings; no more included toppings than the price allows; toppings of the
 * categories of the mode; one topping per charged extra (P-12), at most
 * MAX_EXTRAS per category. Errors are keyed lines.N.field.
 */
class OrderBuilder
{
    public const MAX_EXTRAS = 10;

    public function __construct(private PriceResolver $prices) {}

    /**
     * @param  list<array{product_id: int, size_id: int, topping_mode: string, included?: list<int>, extras?: list<array{topping_id: int, category: string}>, note?: ?string}>  $lines
     * @return list<PricedLine>
     *
     * @throws ValidationException
     */
    public function build(Branch $branch, array $lines): array
    {
        $products = Product::active()->whereKey(array_column($lines, 'product_id'))->get()->keyBy('id');
        $sizes = Size::active()->whereKey(array_column($lines, 'size_id'))->get()->keyBy('id');
        $toppingIds = collect($lines)->flatMap(fn (array $line) => [
            ...($line['included'] ?? []),
            ...array_column($line['extras'] ?? [], 'topping_id'),
        ])->unique()->values();
        $toppings = Topping::active()->with('categories')->whereKey($toppingIds)->get()->keyBy('id');
        $categories = ToppingCategory::all()->keyBy('code');

        $errors = [];
        $priced = [];

        foreach ($lines as $index => $line) {
            $result = $this->line($branch, $line, $products, $sizes, $toppings, $categories);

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
     * @return PricedLine|array{0: string, 1: string} the line, or [field, message]
     */
    private function line(Branch $branch, array $line, Collection $products, Collection $sizes, Collection $toppings, Collection $categories): PricedLine|array
    {
        $product = $products->get($line['product_id']);
        $size = $sizes->get($line['size_id']);
        $mode = ToppingMode::tryFrom($line['topping_mode']);
        $included = array_values($line['included'] ?? []);
        $extras = array_values($line['extras'] ?? []);

        if ($product === null) {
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

            if (! in_array($code, $allowed, true)) {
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

        return new PricedLine($product, $size, $quote, $chosen, $charged, $note === '' ? null : $note);
    }
}
