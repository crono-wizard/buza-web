@extends('layouts.app')

@section('title', 'Corte · BUZA Gestión')
@section('wide', true)

@section('page')
    <div class="flex flex-wrap items-center justify-between gap-4">
        <h1 class="text-2xl font-semibold text-slate-900">Corte de caja</h1>
        <div class="flex gap-2">
            @if ($report->isLive())
                <a href="{{ route('pos.cash.current') }}"
                    class="inline-flex min-h-11 items-center rounded-lg border border-slate-300 bg-white px-5 text-base font-medium text-slate-700 hover:bg-slate-50">Ir a la caja</a>
            @endif
            <a href="{{ route('pos.cash.print', $report->session) }}"
                class="inline-flex min-h-11 items-center rounded-lg bg-buza-blue px-5 text-base font-semibold text-white hover:bg-buza-blue/90">Imprimir</a>
        </div>
    </div>

    <div class="mt-6">
        @include('pos.cash._report', ['report' => $report, 'saleRoute' => 'pos.sales.show'])
    </div>
@endsection
