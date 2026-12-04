@extends('layouts.app')

@section('title', "Venta {$sale->folio} · BUZA Gestión")

@section('page')
    <div class="flex flex-wrap items-center justify-between gap-4">
        <h1 class="text-2xl font-semibold text-slate-900">Venta</h1>
        <a href="{{ route('pos.sales.ticket', $sale) }}"
            class="inline-flex min-h-11 items-center rounded-lg bg-buza-blue px-5 text-base font-semibold text-white hover:bg-buza-blue/90">Imprimir</a>
    </div>

    <div class="mt-6">@include('pos.sales._detail')</div>

    @if ($canVoid)
        @include('pos.sales._void', ['action' => route('pos.sales.void', $sale)])
    @elseif (! $sale->isVoided())
        <p class="mt-6 text-base text-slate-600">La caja de esta venta ya se cerró: solo un admin puede anularla.</p>
    @endif
@endsection
