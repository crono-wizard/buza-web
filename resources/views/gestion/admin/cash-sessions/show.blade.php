@extends('layouts.app')

@section('title', 'Corte · BUZA Gestión')
@section('wide', true)

@section('page')
    <div class="flex flex-wrap items-center justify-between gap-4">
        <h1 class="text-2xl font-semibold text-slate-900">Corte de caja</h1>
        <div class="flex flex-wrap gap-2">
            @if ($canReopen)
                {{-- CAJ-03 / HU-14 --}}
                <form method="POST" action="{{ route('admin.cash-sessions.reopen', $report->session) }}"
                    x-data="confirmSubmit" x-on:submit="confirm" data-confirm="¿Reabrir la caja? El cierre actual se guarda en el historial y se podrá volver a vender.">
                    @csrf
                    <button type="submit" class="inline-flex min-h-11 items-center rounded-lg border border-slate-300 bg-white px-5 text-base font-medium text-slate-700 hover:bg-slate-50">Reabrir caja</button>
                </form>
            @endif
            <x-print-button :url="route('admin.cash-sessions.prints.store', $report->session)" job="cash_report" label="Imprimir corte" />
        </div>
    </div>

    @error('session')
        <p class="mt-4 rounded-lg bg-red-50 px-4 py-3 text-base text-red-900" role="alert">{{ $message }}</p>
    @enderror

    <div class="mt-6">
        @include('pos.cash._report', ['report' => $report, 'saleRoute' => 'admin.sales.show'])
    </div>
@endsection
