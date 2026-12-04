@extends('layouts.app')

@section('title', 'Cortes · BUZA Gestión')

@section('page')
    <h1 class="text-2xl font-semibold text-slate-900">Cortes de la sucursal</h1>

    <ul class="mt-6 space-y-3">
        @forelse ($sessions as $session)
            <li class="flex flex-wrap items-center justify-between gap-4 rounded-xl bg-white p-5 shadow-sm ring-1 ring-slate-200">
                <div>
                    <p class="text-lg font-semibold text-slate-900">
                        {{ $session->business_date->format('d/m/Y') }}
                        @if ($session->isOpen())
                            <span class="ml-2 rounded-full bg-emerald-100 px-2 py-0.5 text-xs font-semibold text-emerald-800">Abierta</span>
                        @endif
                        @if ($session->last_adjusted_at)
                            <span class="ml-2 rounded-full bg-amber-100 px-2 py-0.5 text-xs font-semibold text-amber-900">Ajustado</span>
                        @endif
                    </p>
                    <p class="mt-1 text-sm text-slate-600">
                        Abrió {{ $session->openedBy->name }}
                        @if ($session->closed_at)
                            · Cerró {{ $session->closedBy->name }} a las {{ $session->closed_at->format('H:i') }}
                            · {{ $session->sales_count }} ventas · neto @money($session->net_total)
                        @endif
                    </p>
                </div>
                <a href="{{ route('pos.cash.show', $session) }}"
                    class="inline-flex min-h-11 items-center rounded-lg border border-slate-300 px-5 text-base font-medium text-slate-700 hover:bg-slate-50">Ver corte</a>
            </li>
        @empty
            <li class="rounded-xl bg-white p-5 text-base text-slate-600 ring-1 ring-slate-200">Aún no hay cortes.</li>
        @endforelse
    </ul>

    <div class="mt-6">{{ $sessions->links() }}</div>
@endsection
