@extends('layouts.app')

@section('title', 'Ventas · BUZA Gestión')

@section('page')
    <h1 class="text-2xl font-semibold text-slate-900">Ventas de la caja abierta</h1>

    @if (! $session)
        <p class="mt-6 rounded-xl bg-white p-5 text-base text-slate-600 ring-1 ring-slate-200">
            No hay caja abierta. Las ventas de cajas cerradas están en <a href="{{ route('pos.cash.history') }}" class="text-buza-blue underline">Cortes</a>.
        </p>
    @else
        <ul class="mt-6 space-y-3">
            @forelse ($sales as $sale)
                <li class="flex flex-wrap items-center justify-between gap-4 rounded-xl bg-white p-4 shadow-sm ring-1 ring-slate-200">
                    <div>
                        <p class="text-lg font-semibold text-slate-900">
                            {{ $sale->folio }}
                            @if ($sale->isVoided())
                                <span class="ml-2 rounded-full bg-red-100 px-2 py-0.5 text-xs font-semibold text-red-800">Anulada</span>
                            @endif
                        </p>
                        <p class="mt-1 text-sm text-slate-600">
                            {{ $sale->sold_at->format('H:i') }} · {{ $sale->user->name }} · {{ $sale->items_count }} helados · {{ $sale->payment_method->label() }}
                        </p>
                    </div>
                    <div class="flex items-center gap-3">
                        <span @class(['text-lg font-semibold', 'text-slate-500 line-through' => $sale->isVoided()])>@money($sale->total)</span>
                        <a href="{{ route('pos.sales.show', $sale) }}"
                            class="inline-flex min-h-11 items-center rounded-lg border border-slate-300 px-4 text-base font-medium text-slate-700 hover:bg-slate-50">Ver</a>
                        <a href="{{ route('pos.sales.ticket', $sale) }}"
                            class="inline-flex min-h-11 items-center rounded-lg border border-slate-300 px-4 text-base font-medium text-slate-700 hover:bg-slate-50">Imprimir</a>
                    </div>
                </li>
            @empty
                <li class="rounded-xl bg-white p-5 text-base text-slate-600 ring-1 ring-slate-200">Aún no hay ventas en esta caja.</li>
            @endforelse
        </ul>
    @endif
@endsection
