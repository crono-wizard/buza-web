@extends('layouts.print', ['width' => $sale->branch->ticket_paper_width])

@section('title', "Ticket {$sale->folio}")

@section('content')
    <div class="text-center">
        <p class="text-base font-bold">BUZA</p>
        <p>{{ $sale->branch->name }}</p>
        @if ($sale->branch->address)<p>{{ $sale->branch->address }}</p>@endif
    </div>

    <p class="mt-2">Folio: <strong>{{ $sale->folio }}</strong></p>
    <p>{{ $sale->sold_at->format('d/m/Y H:i') }} · Atendió: {{ $sale->user->name }}</p>
    @if ($sale->isVoided())
        <p class="mt-1 font-bold">ANULADA</p>
    @endif

    <div class="mt-2 border-t border-dashed border-black pt-1">
        @foreach ($sale->items as $item)
            <div class="py-1">
                <div class="flex justify-between gap-2"><span>{{ $item->product_name }} {{ $item->size_name }}</span><span>@money($item->subtotal)</span></div>
                <p>{{ $item->topping_mode->label() }}</p>
                @php($included = $item->toppings->where('kind', \App\Enums\ToppingKind::Included))
                @if ($included->isNotEmpty())<p>Incl.: {{ $included->pluck('topping_name')->join(', ') }}</p>@endif
                @foreach ($item->toppings->where('kind', \App\Enums\ToppingKind::Extra) as $extra)
                    <div class="flex justify-between gap-2"><span>+ {{ $extra->topping_name }}</span><span>@money($extra->unit_price)</span></div>
                @endforeach
                @if ($item->note)<p>Nota: {{ $item->note }}</p>@endif
            </div>
        @endforeach
    </div>

    <div class="mt-1 border-t border-dashed border-black pt-1">
        <div class="flex justify-between"><span>Subtotal</span><span>@money($sale->subtotal)</span></div>
        @if ($sale->discount_type !== \App\Enums\DiscountType::None)
            <div class="flex justify-between"><span>Descuento</span><span>−@money($sale->discount_total)</span></div>
        @endif
        <div class="flex justify-between text-base font-bold"><span>Total</span><span>@money($sale->total)</span></div>
        <p>Pago: {{ $sale->payment_method->label() }}</p>
        @if ($sale->payment_method === \App\Enums\PaymentMethod::Mixed)
            <p>Efectivo @money($sale->cash_amount) · Tarjeta @money($sale->card_amount)</p>
        @endif
        @if ($sale->cash_received !== null)
            <p>Recibido @money($sale->cash_received) · Cambio @money($sale->change())</p>
        @endif
    </div>

    <p class="mt-3 text-center">Gracias por tu visita</p>
    <p class="text-center">Este ticket no es un comprobante fiscal</p>
@endsection
