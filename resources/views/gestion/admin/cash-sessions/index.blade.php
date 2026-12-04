@extends('layouts.app')

@section('title', 'Cajas · BUZA Gestión')

@section('page')
    <h1 class="text-2xl font-semibold text-slate-900">Cajas</h1>

    @include('gestion.admin._filters', ['action' => route('admin.cash-sessions.index'), 'extra' => 'gestion.admin.cash-sessions._filter'])

    {{-- REP-04: summary of the filtered sessions (corte in force) --}}
    <dl class="mt-6 grid grid-cols-2 gap-3 sm:grid-cols-4">
        @foreach ([
            'Cajas' => $summary['sessions'],
            'Con diferencia' => $summary['with_difference'],
            'Faltantes' => \App\Services\Pricing\Money::display($summary['shortage']),
            'Sobrantes' => \App\Services\Pricing\Money::display($summary['overage']),
            'Sin arqueo' => $summary['uncounted'],
            'Ajustadas' => $summary['adjusted'],
            'Abiertas' => $summary['open'],
        ] as $label => $value)
            <div class="min-w-0 rounded-xl bg-white p-3 shadow-sm ring-1 ring-slate-200 sm:p-4">
                <dt class="text-sm text-slate-600">{{ $label }}</dt>
                <dd class="mt-1 text-lg font-semibold break-words text-slate-900 tabular-nums">{{ $value }}</dd>
            </div>
        @endforeach
    </dl>

    <ul class="mt-6 space-y-3">
        @forelse ($sessions as $session)
            @php($inForce = $session->inForce())
            @php($difference = $inForce->cash_difference)
            <li class="rounded-xl bg-white p-4 shadow-sm ring-1 ring-slate-200">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <p class="font-semibold text-slate-900">{{ $session->business_date->format('d/m/Y') }} · {{ $session->branch->name }}</p>
                    <div class="flex flex-wrap gap-1">
                        <span @class(['rounded-full px-2 py-0.5 text-xs font-semibold', 'bg-green-100 text-green-900' => $session->isOpen(), 'bg-slate-100 text-slate-700' => ! $session->isOpen()])>{{ $session->isOpen() ? 'Abierta' : 'Cerrada' }}</span>
                        @if ($session->last_adjusted_at)
                            <span class="rounded-full bg-amber-100 px-2 py-0.5 text-xs font-semibold text-amber-900">Ajustado</span>
                        @endif
                    </div>
                </div>
                <dl class="mt-2 grid grid-cols-3 gap-2 text-sm">
                    <div>
                        <dt class="text-slate-600">Ventas</dt>
                        <dd class="font-semibold tabular-nums">{{ $inForce->sales_count ?? '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-slate-600">Neto</dt>
                        <dd class="font-semibold break-words tabular-nums">{{ $inForce->net_total === null ? '—' : \App\Services\Pricing\Money::display($inForce->net_total) }}</dd>
                    </div>
                    <div>
                        <dt class="text-slate-600">Diferencia</dt>
                        <dd @class(['font-semibold break-words tabular-nums', 'text-red-700' => $difference !== null && $difference < 0, 'text-slate-900' => $difference === null || $difference >= 0])>
                            {{ $difference === null ? ($session->isOpen() ? '—' : 'Sin arqueo') : \App\Services\Pricing\Money::display($difference) }}
                        </dd>
                    </div>
                </dl>
                @if ($session->last_adjusted_at && $session->cash_difference !== null && $session->cash_difference !== $difference)
                    <p class="mt-1 text-xs text-slate-500">Diferencia del cierre original: @money($session->cash_difference)</p>
                @endif
                <a href="{{ route('admin.cash-sessions.show', $session) }}" class="mt-3 inline-flex min-h-11 items-center font-semibold text-buza-blue underline">Ver corte</a>
            </li>
        @empty
            <li class="rounded-xl bg-white p-4 text-slate-600 shadow-sm ring-1 ring-slate-200">No hay cajas en el periodo.</li>
        @endforelse
    </ul>

    <div class="mt-6">{{ $sessions->links() }}</div>
@endsection
