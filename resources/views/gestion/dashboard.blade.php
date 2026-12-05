@extends('layouts.app')

@section('title', 'Panel · BUZA Gestión')

@section('page')
    <h1 class="text-2xl font-semibold text-slate-900">Ingresos</h1>

    @include('gestion.admin._filters', ['action' => route('gestion.home'), 'includeLegacy' => $includeLegacy])

    {{-- Atajos de rango (enlaces, sin JS) --}}
    <nav class="mt-3 flex gap-2" aria-label="Atajos de rango">
        @foreach ($shortcuts as $shortcut)
            <a href="{{ $shortcut['url'] }}" @if ($shortcut['active']) aria-current="true" @endif
                @class([
                    'inline-flex min-h-11 items-center rounded-lg border px-5 text-base font-medium',
                    'border-buza-blue bg-buza-blue text-white' => $shortcut['active'],
                    'border-slate-300 bg-white text-slate-700 hover:bg-slate-50' => ! $shortcut['active'],
                ])>{{ $shortcut['label'] }}</a>
        @endforeach
    </nav>

    {{-- REP-02 --}}
    <dl class="mt-6 grid grid-cols-2 gap-3 sm:grid-cols-4">
        @foreach ([
            'Ingresos netos' => \App\Services\Pricing\Money::display($metrics['net']),
            'Órdenes' => $metrics['sales'],
            'Helados' => $metrics['items'],
            'Otras piezas' => $metrics['other_items'],
            'Toppings sueltos' => $metrics['topping_items'],
            'Ticket promedio' => \App\Services\Pricing\Money::display($metrics['average']),
            'Promedio por helado' => \App\Services\Pricing\Money::display($metrics['average_item']),
            'Bruto' => \App\Services\Pricing\Money::display($metrics['gross']),
            'Efectivo' => \App\Services\Pricing\Money::display($metrics['cash']),
            'Tarjeta' => \App\Services\Pricing\Money::display($metrics['card']),
            'Extras' => \App\Services\Pricing\Money::display($metrics['extras']),
            'Descuentos' => \App\Services\Pricing\Money::display($metrics['discounts']),
            'Retiros' => \App\Services\Pricing\Money::display($metrics['withdrawals']),
            'Gastos' => \App\Services\Pricing\Money::display($metrics['expenses']),
            'Ventas manuales' => $metrics['manual'],
        ] as $label => $value)
            <div class="min-w-0 rounded-xl bg-white p-3 shadow-sm ring-1 ring-slate-200 sm:p-4">
                <dt class="text-sm text-slate-600">{{ $label }}</dt>
                <dd class="mt-1 text-lg font-semibold break-words text-slate-900 tabular-nums sm:text-xl">{{ $value }}</dd>
            </div>
        @endforeach
    </dl>

    {{-- P-42: pieces per category (Helados, Panadería, Cafetería...) --}}
    @if ($categories !== [])
        <section class="mt-6 rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-200 sm:p-5">
            <h2 class="text-lg font-semibold text-slate-900">Por categoría</h2>
            <ul class="mt-3 divide-y divide-slate-100">
                @foreach ($categories as $category)
                    <li class="flex items-baseline justify-between gap-3 py-2">
                        <span class="min-w-0 break-words font-medium text-slate-900">{{ $category['name'] }}</span>
                        <span class="shrink-0 text-sm text-slate-600 tabular-nums">{{ $category['pieces'] }} {{ $category['pieces'] === 1 ? 'pieza' : 'piezas' }} · <span class="font-semibold text-slate-900">@money($category['total'])</span></span>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    {{-- REP-01: revenue per day --}}
    <section class="mt-6 rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-200 sm:p-5">
        <h2 class="text-lg font-semibold text-slate-900">Por día</h2>
        <table class="mt-3 w-full text-left text-sm sm:text-base">
            <thead class="text-sm text-slate-600">
                <tr><th class="py-2">Día</th><th class="py-2 text-right">Órdenes</th><th class="py-2 text-right">Ingresos</th><th class="w-1/3 py-2"><span class="sr-only">Barra</span></th></tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @foreach ($days as $day)
                    @php($percent = $max->isZero() ? 0 : (int) round($day['total']->cents * 20 / $max->cents) * 5)
                    <tr>
                        <td class="py-2">{{ $day['date']->translatedFormat('D d/m') }}</td>
                        <td class="py-2 text-right">{{ $day['sales'] }}</td>
                        <td class="py-2 text-right font-semibold">@money($day['total'])</td>
                        <td class="py-2 pl-2 sm:pl-4">
                            <meter min="0" max="100" value="{{ $percent }}" class="h-3 w-full" aria-label="{{ $percent }} %"></meter>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </section>
@endsection
