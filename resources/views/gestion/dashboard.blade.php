@extends('layouts.app')

@section('title', 'Panel · BUZA Gestión')

@section('page')
    <h1 class="text-2xl font-semibold text-slate-900">Ingresos</h1>

    @include('gestion.admin._filters', ['action' => route('gestion.home')])

    {{-- REP-02 --}}
    <dl class="mt-6 grid grid-cols-2 gap-3 sm:grid-cols-4">
        @foreach ([
            'Total' => \App\Services\Pricing\Money::display($metrics['net']),
            'Ventas' => $metrics['sales'],
            'Helados' => $metrics['items'],
            'Ticket promedio' => \App\Services\Pricing\Money::display($metrics['average']),
            'Efectivo' => \App\Services\Pricing\Money::display($metrics['cash']),
            'Tarjeta' => \App\Services\Pricing\Money::display($metrics['card']),
            'Extras' => \App\Services\Pricing\Money::display($metrics['extras']),
            'Descuentos' => \App\Services\Pricing\Money::display($metrics['discounts']),
            'Retiros' => \App\Services\Pricing\Money::display($metrics['withdrawals']),
            'Gastos' => \App\Services\Pricing\Money::display($metrics['expenses']),
            'Ventas manuales' => $metrics['manual'],
        ] as $label => $value)
            <div class="rounded-xl bg-white p-4 shadow-sm ring-1 ring-slate-200">
                <dt class="text-sm text-slate-600">{{ $label }}</dt>
                <dd class="mt-1 text-xl font-semibold text-slate-900">{{ $value }}</dd>
            </div>
        @endforeach
    </dl>

    {{-- REP-01: revenue per day --}}
    <section class="mt-6 rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200">
        <h2 class="text-lg font-semibold text-slate-900">Por día</h2>
        <table class="mt-3 w-full text-left text-base">
            <thead class="text-sm text-slate-600">
                <tr><th class="py-2">Día</th><th class="py-2 text-right">Ventas</th><th class="py-2 text-right">Ingresos</th><th class="w-1/3 py-2"><span class="sr-only">Barra</span></th></tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @foreach ($days as $day)
                    @php($percent = $max->isZero() ? 0 : (int) round($day['total']->cents * 20 / $max->cents) * 5)
                    <tr>
                        <td class="py-2">{{ $day['date']->translatedFormat('D d/m') }}</td>
                        <td class="py-2 text-right">{{ $day['sales'] }}</td>
                        <td class="py-2 text-right font-semibold">@money($day['total'])</td>
                        <td class="py-2 pl-4">
                            <meter min="0" max="100" value="{{ $percent }}" class="h-3 w-full" aria-label="{{ $percent }} %"></meter>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </section>
@endsection
