@extends('layouts.app')

@section('title', 'Descuentos · Reportes · BUZA Gestión')

@section('page')
    <h1 class="text-2xl font-semibold text-slate-900">Descuentos y anulaciones</h1>

    @include('gestion.admin.reports._tabs')

    @include('gestion.admin._filters', ['action' => route('admin.reports.discounts'), 'includeLegacy' => $includeLegacy])

    <dl class="mt-6 grid grid-cols-2 gap-3 sm:grid-cols-4">
        @foreach ([
            'Ventas con descuento' => $discounts['count'],
            'Total descontado' => \App\Services\Pricing\Money::display($discounts['total']),
            'Anuladas' => $voids['count'],
            'Anuladas tras el cierre' => $voids['after_close'],
        ] as $label => $value)
            <div class="min-w-0 rounded-xl bg-white p-3 shadow-sm ring-1 ring-slate-200 sm:p-4">
                <dt class="text-sm text-slate-600">{{ $label }}</dt>
                <dd class="mt-1 text-lg font-semibold break-words text-slate-900 tabular-nums">{{ $value }}</dd>
            </div>
        @endforeach
    </dl>

    @php($box = 'mt-6 rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-200 sm:p-5')
    @php($row = 'flex items-baseline justify-between gap-3 py-2')

    <section class="{{ $box }}">
        <h2 class="text-lg font-semibold text-slate-900">Descuentos por usuario</h2>
        <ul class="mt-2 divide-y divide-slate-100">
            @forelse ($byUser as $item)
                <li class="{{ $row }}">
                    <span class="min-w-0 break-words">{{ $item['name'] }}</span>
                    <span class="shrink-0 text-sm text-slate-600 tabular-nums">{{ $item['count'] }} · <span class="font-semibold text-slate-900">@money($item['total'])</span></span>
                </li>
            @empty
                <li class="py-2 text-slate-600">Sin descuentos en el periodo.</li>
            @endforelse
        </ul>
    </section>

    <section class="{{ $box }}">
        <h2 class="text-lg font-semibold text-slate-900">Descuentos por motivo</h2>
        <ul class="mt-2 divide-y divide-slate-100">
            @forelse ($byReason as $item)
                <li class="{{ $row }}">
                    <span class="min-w-0 break-words">{{ $item['reason'] }} <span class="text-sm text-slate-500">({{ $item['type'] }})</span></span>
                    <span class="shrink-0 text-sm text-slate-600 tabular-nums">{{ $item['count'] }} · <span class="font-semibold text-slate-900">@money($item['total'])</span></span>
                </li>
            @empty
                <li class="py-2 text-slate-600">Sin descuentos en el periodo.</li>
            @endforelse
        </ul>
    </section>

    <section class="{{ $box }}">
        <h2 class="text-lg font-semibold text-slate-900">Anulaciones</h2>
        <p class="mt-1 text-sm text-slate-600">Total anulado: <span class="font-semibold text-slate-900">@money($voids['total'])</span>. "Tras el cierre": anuladas con la caja ya cerrada (generan un ajuste del corte).</p>
        <ul class="mt-2 divide-y divide-slate-100">
            @forelse ($voidsByUser as $item)
                <li class="py-2">
                    <div class="flex items-baseline justify-between gap-3">
                        <span class="min-w-0 break-words">{{ $item['name'] }}</span>
                        <span class="shrink-0 text-sm text-slate-600 tabular-nums">{{ $item['count'] }} · <span class="font-semibold text-slate-900">@money($item['total'])</span></span>
                    </div>
                    <p class="text-sm text-slate-600">Tras el cierre: <span class="tabular-nums">{{ $item['after_close'] }}</span></p>
                </li>
            @empty
                <li class="py-2 text-slate-600">Sin anulaciones en el periodo.</li>
            @endforelse
        </ul>
    </section>
@endsection
