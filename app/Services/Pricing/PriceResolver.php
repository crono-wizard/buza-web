<?php

namespace App\Services\Pricing;

use App\Data\PriceQuote;
use App\Data\PriceRow;
use App\Enums\ToppingMode;
use App\Models\Branch;
use App\Models\BranchSizePrice;
use App\Models\BranchToppingCategoryPrice;
use App\Models\Size;
use App\Models\SizePrice;
use App\Models\ToppingCategory;
use Illuminate\Database\Eloquent\ModelNotFoundException;

/**
 * Effective prices of a branch (PRE-01..03): the branch override when there is
 * one, otherwise the base price. Included toppings are always global.
 * Whether a size or topping can be sold (active) is checked by the POS.
 */
class PriceResolver
{
    /**
     * Price of one ice cream: size × mode in the branch plus its extras.
     *
     * @param  array<string, int>  $extras  extras per category code (sweet, healthy)
     *
     * @throws ModelNotFoundException the size has no price for the mode
     * @throws \InvalidArgumentException extras not allowed by the mode
     */
    public function quote(Branch $branch, Size $size, ToppingMode $mode, array $extras = []): PriceQuote
    {
        $sizePrice = SizePrice::where('size_id', $size->id)->where('topping_mode', $mode)->firstOrFail();

        $override = BranchSizePrice::where('branch_id', $branch->id)
            ->where('size_price_id', $sizePrice->id)
            ->value('price');

        return PriceQuote::calculate(
            $mode,
            Money::of($override ?? $sizePrice->price),
            $sizePrice->included_toppings,
            $this->extraPrices($branch),
            $extras,
        );
    }

    /**
     * Effective extra price of every category in the branch.
     *
     * @return array<string, Money> by category code
     */
    public function extraPrices(Branch $branch): array
    {
        return collect($this->extraRows($branch))
            ->mapWithKeys(fn (PriceRow $row, string $code) => [$code => $row->effective()])
            ->all();
    }

    /**
     * Every size × mode price of the branch, ordered as the base matrix.
     *
     * @return list<PriceRow> id = size_price id
     */
    public function sizeRows(Branch $branch): array
    {
        $overrides = BranchSizePrice::where('branch_id', $branch->id)->pluck('price', 'size_price_id');

        return Size::ordered()->with('prices')->get()
            ->flatMap(fn (Size $size) => collect(ToppingMode::cases())
                ->map(fn (ToppingMode $mode) => $size->priceFor($mode))
                ->filter()
                ->map(fn (SizePrice $price) => new PriceRow(
                    id: $price->id,
                    label: "{$size->name} · {$price->topping_mode->label()}",
                    base: $price->money(),
                    override: isset($overrides[$price->id]) ? Money::of($overrides[$price->id]) : null,
                    includedToppings: $price->included_toppings,
                )))
            ->values()
            ->all();
    }

    /**
     * Extra price of every category in the branch.
     *
     * @return array<string, PriceRow> by category code; id = category id
     */
    public function extraRows(Branch $branch): array
    {
        $overrides = BranchToppingCategoryPrice::where('branch_id', $branch->id)
            ->pluck('extra_price', 'topping_category_id');

        return ToppingCategory::ordered()->get()
            ->mapWithKeys(fn (ToppingCategory $category) => [$category->code => new PriceRow(
                id: $category->id,
                label: $category->name,
                base: $category->money(),
                override: isset($overrides[$category->id]) ? Money::of($overrides[$category->id]) : null,
            )])
            ->all();
    }
}
