{{-- Detail of a sale: lines with frozen names and prices, discount and payment. --}}
<section class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <h2 class="text-xl font-semibold text-slate-900">
                {{ $sale->folio }}
                @if ($sale->isVoided())
                    <span class="ml-2 rounded-full bg-red-100 px-2 py-0.5 text-sm font-semibold text-red-800">Anulada</span>
                @endif
                @if ($sale->isLegacy())
                    <span class="ml-2 rounded-full bg-slate-200 px-2 py-0.5 text-sm font-semibold text-slate-700">Legacy</span>
                @endif
            </h2>
            <p class="mt-1 text-sm text-slate-600">
                {{ $sale->sold_at->format('d/m/Y H:i') }} · Atendió {{ $sale->user->name }}
            </p>
        </div>
        <p class="text-2xl font-bold text-slate-900">@money($sale->total)</p>
    </div>

    @if ($sale->isVoided())
        <p class="mt-4 rounded-lg bg-red-50 px-4 py-3 text-base text-red-900">
            Anulada por {{ $sale->voidedBy->name }} el {{ $sale->voided_at->format('d/m/Y H:i') }}: {{ $sale->void_reason }}
        </p>
    @endif

    <ol class="mt-4 divide-y divide-slate-100">
        @foreach ($sale->items as $item)
            <li class="py-3">
                <div class="flex justify-between gap-4 text-base">
                    @if ($item->isIceCream())
                        <span class="font-semibold text-slate-900">{{ $item->product_name }} {{ $item->size_name }} · {{ $item->topping_mode->label() }}</span>
                    @elseif ($item->isTopping())
                        <span class="font-semibold text-slate-900">{{ $item->quantity }} x {{ $item->standaloneLabel() }}</span>
                    @else
                        <span class="font-semibold text-slate-900">{{ $item->quantity }} x {{ $item->product_name }}</span>
                    @endif
                    <span>@money($item->subtotal)</span>
                </div>
                @php($included = $item->toppings->where('kind', \App\Enums\ToppingKind::Included))
                @php($extras = $item->toppings->where('kind', \App\Enums\ToppingKind::Extra))
                @if ($included->isNotEmpty())
                    <p class="text-sm text-slate-600">Incluidos: {{ $included->pluck('topping_name')->join(', ') }}</p>
                @endif
                @foreach ($extras as $extra)
                    <p class="text-sm text-slate-600">Extra {{ $extra->topping_name }} @money($extra->unit_price)</p>
                @endforeach
                @if ($item->kind->byQuantity() && $item->quantity > 1)
                    <p class="text-sm text-slate-600">@money($item->unit_price) c/u</p>
                @endif
                @if ($item->note)
                    <p class="text-sm text-slate-600">Nota: {{ $item->note }}</p>
                @endif
                @if ((float) $item->discount_amount > 0)
                    <p class="text-sm text-slate-600">Descuento de la línea: −@money($item->discount_amount)</p>
                @endif
            </li>
        @endforeach
    </ol>

    <dl class="mt-4 space-y-1 border-t border-slate-200 pt-4 text-base">
        <div class="flex justify-between"><dt>Subtotal</dt><dd>@money($sale->subtotal)</dd></div>
        @if ($sale->discount_type !== \App\Enums\DiscountType::None)
            <div class="flex justify-between">
                <dt>Descuento ({{ $sale->discount_type === \App\Enums\DiscountType::Percent ? rtrim(rtrim($sale->discount_value, '0'), '.').' %' : 'monto' }}: {{ $sale->discount_reason }})</dt>
                <dd>−@money($sale->discount_total)</dd>
            </div>
        @endif
        <div class="flex justify-between text-lg font-semibold"><dt>Total</dt><dd>@money($sale->total)</dd></div>
        <div class="flex justify-between"><dt>Pago</dt><dd>{{ $sale->payment_method->label() }}</dd></div>
        @if ($sale->payment_method === \App\Enums\PaymentMethod::Mixed)
            <div class="flex justify-between text-sm text-slate-600"><dt>Efectivo / Tarjeta</dt><dd>@money($sale->cash_amount) / @money($sale->card_amount)</dd></div>
        @endif
        @if ($sale->cash_received !== null)
            <div class="flex justify-between text-sm text-slate-600"><dt>Recibido / Cambio</dt><dd>@money($sale->cash_received) / @money($sale->change())</dd></div>
        @endif
    </dl>
</section>
