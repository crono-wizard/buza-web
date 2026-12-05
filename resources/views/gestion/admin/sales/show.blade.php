@extends('layouts.app')

@section('title', "Venta {$sale->folio} · BUZA Gestión")

@section('page')
    <div class="flex flex-wrap items-center justify-between gap-4">
        <h1 class="text-2xl font-semibold text-slate-900">Venta · {{ $sale->branch->name }}</h1>
        @unless ($sale->isLegacy())
            <div class="flex gap-2">
                <a href="{{ route('admin.cash-sessions.show', $sale->cash_session_id) }}"
                    class="inline-flex min-h-11 items-center rounded-lg border border-slate-300 bg-white px-5 text-base font-medium text-slate-700 hover:bg-slate-50">Ver corte</a>
                <x-print-button :url="route('admin.sales.prints.store', $sale)" job="reprint" label="Reimprimir" />
            </div>
        @endunless
    </div>

    {{-- P-45: legacy sales are read only (no cash session, never voided nor reprinted). --}}
    @if ($sale->isLegacy())
        <p class="mt-6 rounded-lg bg-slate-100 px-4 py-3 text-base text-slate-700">
            Venta del sistema anterior (folio original: {{ $sale->legacy_folio }}). Solo lectura: no pertenece a ninguna caja, no se anula ni se reimprime.
        </p>
    @endif

    <div class="mt-6">@include('pos.sales._detail')</div>

    @unless ($sale->isVoided() || $sale->isLegacy())
        @unless ($sale->cashSession->isOpen())
            <p class="mt-6 rounded-lg bg-amber-50 px-4 py-3 text-base text-amber-900">
                La caja de esta venta ya se cerró: si la anulas, el corte original se conserva y se marca como "Ajustado".
            </p>
        @endunless
        @include('pos.sales._void', ['action' => route('admin.sales.void', $sale)])
    @endunless
@endsection
