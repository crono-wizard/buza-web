{{-- Corte de caja (CAJ-04, CAJ-05, CAJ-06, CAJ-11). $report: App\Data\CashReport; $saleRoute: route of a sale. --}}
@php
    $session = $report->session;
    $totals = $report->current();
    $summary = $totals->summary;
    $card = 'rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200';
@endphp

<section class="{{ $card }}">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <h2 class="text-xl font-semibold text-slate-900">
                Corte {{ $session->branch->name }} · {{ $session->business_date->format('d/m/Y') }}
            </h2>
            <p class="mt-1 text-sm text-slate-600">
                Abrió {{ $session->openedBy->name }} a las {{ $session->opened_at->format('H:i') }} con fondo de @money($session->opening_float)
                @if ($session->closed_at)
                    · Cerró {{ $session->closedBy->name }} el {{ $session->closed_at->format('d/m/Y H:i') }}
                @endif
                @if ($session->reopened_at)
                    · Reabierta el {{ $session->reopened_at->format('d/m/Y H:i') }}
                @endif
            </p>
        </div>
        <div class="flex flex-wrap gap-2">
            @if ($report->isLive())
                <span class="rounded-full bg-emerald-100 px-3 py-1 text-sm font-semibold text-emerald-800">En curso</span>
            @else
                <span class="rounded-full bg-slate-200 px-3 py-1 text-sm font-semibold text-slate-800">Cerrada</span>
            @endif
            @if ($report->adjusted)
                <span class="rounded-full bg-amber-100 px-3 py-1 text-sm font-semibold text-amber-900">Ajustado</span>
            @endif
        </div>
    </div>

    <dl class="mt-5 grid grid-cols-2 gap-3 sm:grid-cols-4">
        @foreach ([
            'Total neto' => \App\Services\Pricing\Money::display($totals->money('net_total')),
            'Ventas' => $totals->count('sales_count'),
            'Helados' => $totals->count('items_count'),
            // P-47: counted apart, only when the corte has any (older cortes have no key).
            ...(($totals->summary['standalone']['count'] ?? 0) > 0 ? ['Toppings sueltos' => $totals->summary['standalone']['count'].' · '.\App\Services\Pricing\Money::display($totals->summary['standalone']['total'])] : []),
            'Ticket promedio' => \App\Services\Pricing\Money::display($totals->averageTicket()),
            'Efectivo vendido' => \App\Services\Pricing\Money::display($totals->money('cash_total')),
            'Tarjeta' => \App\Services\Pricing\Money::display($totals->money('card_total')),
            'Extras' => \App\Services\Pricing\Money::display($totals->money('extras_total')),
            'Descuentos' => \App\Services\Pricing\Money::display($totals->money('discount_total')),
        ] as $label => $value)
            <div class="rounded-xl bg-slate-50 p-3">
                <dt class="text-sm text-slate-600">{{ $label }}</dt>
                <dd class="mt-1 text-xl font-semibold text-slate-900">{{ $value }}</dd>
            </div>
        @endforeach
    </dl>

    <h3 class="mt-6 text-lg font-semibold text-slate-900">Efectivo en caja</h3>
    <dl class="mt-2 divide-y divide-slate-100 text-base">
        @foreach ([
            'Fondo inicial' => \App\Services\Pricing\Money::display($session->opening_float),
            '+ Efectivo vendido' => \App\Services\Pricing\Money::display($totals->money('cash_total')),
            '− Retiros' => \App\Services\Pricing\Money::display($totals->money('withdrawals_total')),
            '− Gastos' => \App\Services\Pricing\Money::display($totals->money('expenses_total')),
            'Efectivo esperado' => \App\Services\Pricing\Money::display($totals->money('expected_cash')),
        ] as $label => $value)
            <div class="flex justify-between py-2">
                <dt class="text-slate-600">{{ $label }}</dt>
                <dd class="font-semibold text-slate-900">{{ $value }}</dd>
            </div>
        @endforeach
        @if ($totals->countedCash)
            <div class="flex justify-between py-2">
                <dt class="text-slate-600">Efectivo contado</dt>
                <dd class="font-semibold text-slate-900">@money($totals->countedCash)</dd>
            </div>
            <div class="flex justify-between py-2">
                <dt class="text-slate-600">Diferencia</dt>
                <dd @class(['font-semibold', 'text-red-700' => $totals->cashDifference->isNegative(), 'text-slate-900' => ! $totals->cashDifference->isNegative()])>
                    @money($totals->cashDifference)
                </dd>
            </div>
        @elseif (! $report->isLive())
            <div class="flex justify-between py-2">
                <dt class="text-slate-600">Efectivo contado</dt>
                <dd class="text-slate-600">Sin arqueo</dd>
            </div>
        @endif
    </dl>
</section>

@if ($report->adjusted)
    <section class="{{ $card }} mt-6">
        <h2 class="text-xl font-semibold text-slate-900">Ajustado</h2>
        <p class="mt-1 text-sm text-slate-600">
            {{ $report->adjustment->reason->label() }}
            @if ($report->adjustment->sale) (venta {{ $report->adjustment->sale->folio }}) @endif
            · {{ $report->adjustment->user->name }} · {{ $report->adjustment->created_at->format('d/m/Y H:i') }}.
            El corte original no cambia; estos son los totales vigentes.
        </p>
        <div class="mt-4 overflow-x-auto">
            <table class="w-full text-left text-base">
                <thead class="text-sm text-slate-600">
                    <tr><th class="py-2">Concepto</th><th class="py-2 text-right">Original</th><th class="py-2 text-right">Ajustado</th><th class="py-2 text-right">Diferencia</th></tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach (\App\Data\CashTotals::COUNTS as $key => $label)
                        <tr>
                            <td class="py-2">{{ $label }}</td>
                            <td class="py-2 text-right">{{ $report->totals->count($key) }}</td>
                            <td class="py-2 text-right">{{ $report->adjusted->count($key) }}</td>
                            <td class="py-2 text-right">{{ $report->adjusted->count($key) - $report->totals->count($key) }}</td>
                        </tr>
                    @endforeach
                    @foreach (\App\Data\CashTotals::MONEY as $key => $label)
                        <tr>
                            <td class="py-2">{{ $label }}</td>
                            <td class="py-2 text-right">@money($report->totals->money($key))</td>
                            <td class="py-2 text-right">@money($report->adjusted->money($key))</td>
                            <td class="py-2 text-right">@money($report->difference($key))</td>
                        </tr>
                    @endforeach
                    @if ($report->adjusted->cashDifference)
                        <tr>
                            <td class="py-2">Diferencia de efectivo</td>
                            <td class="py-2 text-right">@money($report->totals->cashDifference)</td>
                            <td class="py-2 text-right">@money($report->adjusted->cashDifference)</td>
                            <td class="py-2 text-right"></td>
                        </tr>
                    @endif
                </tbody>
            </table>
        </div>
    </section>
@endif

<div class="mt-6 grid gap-6 lg:grid-cols-2">
    @foreach (['categories' => 'Por categoría', 'products' => 'Por producto', 'sizes' => 'Por tamaño (helados)', 'modes' => 'Por modalidad (helados)'] as $key => $title)
        <section class="{{ $card }}">
            <h3 class="text-lg font-semibold text-slate-900">{{ $title }}</h3>
            @forelse ($summary[$key] ?? [] as $row)
                <div class="flex justify-between border-b border-slate-100 py-2 text-base">
                    <span>{{ $row['name'] }}</span>
                    <span>{{ $row['count'] }} · @money($row['total'])</span>
                </div>
            @empty
                <p class="mt-2 text-sm text-slate-600">Sin ventas.</p>
            @endforelse
        </section>
    @endforeach

    <section class="{{ $card }}">
        <h3 class="text-lg font-semibold text-slate-900">Por topping</h3>
        @forelse ($summary['toppings'] ?? [] as $row)
            <div class="flex justify-between border-b border-slate-100 py-2 text-base">
                <span>{{ $row['name'] }}</span>
                <span>
                    {{ $row['included'] }} incluidos · {{ $row['extra'] }} extras (@money($row['extras_total']))
                    @if (($row['standalone'] ?? 0) > 0)
                        · {{ $row['standalone'] }} sueltos (@money($row['standalone_total']))
                    @endif
                </span>
            </div>
        @empty
            <p class="mt-2 text-sm text-slate-600">Sin toppings.</p>
        @endforelse
    </section>

    <section class="{{ $card }}">
        <h3 class="text-lg font-semibold text-slate-900">Descuentos</h3>
        @forelse ($summary['discounts'] ?? [] as $row)
            <div class="flex justify-between border-b border-slate-100 py-2 text-base">
                <span>{{ $row['type'] }} · {{ $row['reason'] }}</span>
                <span>{{ $row['count'] }} · @money($row['total'])</span>
            </div>
        @empty
            <p class="mt-2 text-sm text-slate-600">Sin descuentos.</p>
        @endforelse
    </section>

    <section class="{{ $card }}">
        <h3 class="text-lg font-semibold text-slate-900">Movimientos de efectivo</h3>
        @forelse ($summary['movements'] ?? [] as $row)
            <div class="flex justify-between border-b border-slate-100 py-2 text-base">
                <span>{{ $row['at'] }} · {{ $row['type'] }} · {{ $row['reason'] }} · {{ $row['user'] }}</span>
                <span>@money($row['amount'])</span>
            </div>
        @empty
            <p class="mt-2 text-sm text-slate-600">Sin movimientos.</p>
        @endforelse
    </section>
</div>

<section class="{{ $card }} mt-6">
    <h3 class="text-lg font-semibold text-slate-900">Anuladas</h3>
    @forelse ($summary['voided'] ?? [] as $row)
        <div class="flex flex-wrap justify-between gap-2 border-b border-slate-100 py-2 text-base">
            <span>
                {{ $row['folio'] }} · {{ $row['reason'] }} · {{ $row['by'] }} · {{ $row['at'] }}
                @if ($row['after_close'])
                    <span class="ml-1 rounded-full bg-amber-100 px-2 py-0.5 text-xs font-semibold text-amber-900">Anulada después del cierre</span>
                @endif
            </span>
            <span class="text-slate-500 line-through">@money($row['total'])</span>
        </div>
    @empty
        <p class="mt-2 text-sm text-slate-600">Ninguna.</p>
    @endforelse
</section>

<section class="{{ $card }} mt-6">
    <h3 class="text-lg font-semibold text-slate-900">Ventas ({{ $report->sales->count() }})</h3>
    <div class="mt-2 overflow-x-auto">
        <table class="w-full text-left text-base">
            <thead class="text-sm text-slate-600">
                <tr><th class="py-2">Folio</th><th class="py-2">Hora</th><th class="py-2">Atendió</th><th class="py-2">Pago</th><th class="py-2 text-right">Total</th></tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @foreach ($report->sales as $sale)
                    <tr>
                        <td class="py-2">
                            <a href="{{ route($saleRoute, $sale) }}" class="font-semibold text-buza-blue underline">{{ $sale->folio }}</a>
                            @if ($sale->isVoided())
                                <span class="ml-1 rounded-full bg-red-100 px-2 py-0.5 text-xs font-semibold text-red-800">Anulada</span>
                            @endif
                        </td>
                        <td class="py-2">{{ $sale->sold_at->format('H:i') }}</td>
                        <td class="py-2">{{ $sale->user->name }}</td>
                        <td class="py-2">{{ $sale->payment_method->label() }}</td>
                        <td @class(['py-2 text-right', 'text-slate-500 line-through' => $sale->isVoided()])>@money($sale->total)</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</section>

@if ($report->replaced->isNotEmpty())
    <section class="{{ $card }} mt-6">
        <h3 class="text-lg font-semibold text-slate-900">Cierres reemplazados por reapertura</h3>
        @foreach ($report->replaced as $closing)
            <p class="border-b border-slate-100 py-2 text-base">
                Cerró {{ $closing->supersededClosedBy->name }} el {{ $closing->superseded_closed_at->format('d/m/Y H:i') }}:
                {{ $closing->sales_count }} ventas, neto @money($closing->net_total), esperado @money($closing->expected_cash)
                @if ($closing->counted_cash !== null) , contado @money($closing->counted_cash) (diferencia @money($closing->cash_difference)) @endif
                · reabrió {{ $closing->user->name }} el {{ $closing->created_at->format('d/m/Y H:i') }}.
            </p>
        @endforeach
    </section>
@endif
