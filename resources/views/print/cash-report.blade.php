@extends('layouts.print', ['width' => $report->session->branch->ticket_paper_width])

@section('title', 'Corte de caja')

@section('content')
    @php($session = $report->session)
    @php($totals = $report->current())

    <div class="text-center">
        <p class="text-base font-bold">CORTE DE CAJA</p>
        <p>{{ $session->branch->name }} · {{ $session->business_date->format('d/m/Y') }}</p>
        <p>{{ $report->isLive() ? 'EN CURSO' : 'CERRADA' }}@if ($report->adjusted) · AJUSTADO @endif</p>
    </div>

    <p class="mt-2">Abrió: {{ $session->openedBy->name }} {{ $session->opened_at->format('H:i') }}</p>
    @if ($session->closed_at)<p>Cerró: {{ $session->closedBy->name }} {{ $session->closed_at->format('d/m/Y H:i') }}</p>@endif

    <div class="mt-2 border-t border-dashed border-black pt-1">
        @foreach (['Ventas' => $totals->count('sales_count'), 'Helados' => $totals->count('items_count'), 'Anuladas' => $totals->count('voided_count')] as $label => $value)
            <div class="flex justify-between"><span>{{ $label }}</span><span>{{ $value }}</span></div>
        @endforeach
        @foreach (['gross_total' => 'Bruto', 'discount_total' => 'Descuentos', 'net_total' => 'Neto', 'extras_total' => 'Extras', 'cash_total' => 'Efectivo', 'card_total' => 'Tarjeta'] as $key => $label)
            <div class="flex justify-between"><span>{{ $label }}</span><span>@money($totals->money($key))</span></div>
        @endforeach
        <div class="flex justify-between"><span>Ticket promedio</span><span>@money($totals->averageTicket())</span></div>
    </div>

    <div class="mt-1 border-t border-dashed border-black pt-1">
        <div class="flex justify-between"><span>Fondo</span><span>@money($session->opening_float)</span></div>
        <div class="flex justify-between"><span>Retiros</span><span>@money($totals->money('withdrawals_total'))</span></div>
        <div class="flex justify-between"><span>Gastos</span><span>@money($totals->money('expenses_total'))</span></div>
        <div class="flex justify-between font-bold"><span>Esperado</span><span>@money($totals->money('expected_cash'))</span></div>
        @if ($totals->countedCash)
            <div class="flex justify-between"><span>Contado</span><span>@money($totals->countedCash)</span></div>
            <div class="flex justify-between"><span>Diferencia</span><span>@money($totals->cashDifference)</span></div>
        @endif
    </div>

    @if ($report->adjusted)
        <div class="mt-1 border-t border-dashed border-black pt-1">
            <p class="font-bold">Original</p>
            <div class="flex justify-between"><span>Neto</span><span>@money($report->totals->money('net_total'))</span></div>
            <div class="flex justify-between"><span>Esperado</span><span>@money($report->totals->money('expected_cash'))</span></div>
            <div class="flex justify-between"><span>Dif. neto</span><span>@money($report->difference('net_total'))</span></div>
        </div>
    @endif

    @foreach (['products' => 'Productos', 'sizes' => 'Tamaños', 'modes' => 'Modalidades'] as $key => $title)
        <div class="mt-1 border-t border-dashed border-black pt-1">
            <p class="font-bold">{{ $title }}</p>
            @foreach ($totals->summary[$key] ?? [] as $row)
                <div class="flex justify-between"><span>{{ $row['name'] }} x{{ $row['count'] }}</span><span>@money($row['total'])</span></div>
            @endforeach
        </div>
    @endforeach

    <div class="mt-1 border-t border-dashed border-black pt-1">
        <p class="font-bold">Toppings</p>
        @foreach ($totals->summary['toppings'] ?? [] as $row)
            <p>{{ $row['name'] }}: {{ $row['included'] }} incl. / {{ $row['extra'] }} extra</p>
        @endforeach
    </div>

    @if (! empty($totals->summary['discounts']))
        <div class="mt-1 border-t border-dashed border-black pt-1">
            <p class="font-bold">Descuentos</p>
            @foreach ($totals->summary['discounts'] as $row)
                <div class="flex justify-between"><span>{{ $row['reason'] }} x{{ $row['count'] }}</span><span>@money($row['total'])</span></div>
            @endforeach
        </div>
    @endif

    @if (! empty($totals->summary['movements']))
        <div class="mt-1 border-t border-dashed border-black pt-1">
            <p class="font-bold">Movimientos</p>
            @foreach ($totals->summary['movements'] as $row)
                <div class="flex justify-between"><span>{{ $row['type'] }}: {{ $row['reason'] }}</span><span>@money($row['amount'])</span></div>
            @endforeach
        </div>
    @endif

    @if (! empty($totals->summary['voided']))
        <div class="mt-1 border-t border-dashed border-black pt-1">
            <p class="font-bold">Anuladas</p>
            @foreach ($totals->summary['voided'] as $row)
                <p>{{ $row['folio'] }} @money($row['total']) {{ $row['after_close'] ? '(después del cierre)' : '' }}</p>
            @endforeach
        </div>
    @endif
@endsection
