@extends('layouts.app')

@section('title', 'Reportes · BUZA Gestión')

@section('page')
    <h1 class="text-2xl font-semibold text-slate-900">Reportes</h1>

    @include('gestion.admin.reports._tabs')

    @include('gestion.admin._filters', ['action' => route('admin.reports.index'), 'includeLegacy' => $includeLegacy])

    <p class="mt-4 text-sm text-slate-600">Solo ventas cobradas; las anuladas no suman (se ven aparte en Descuentos).</p>

    @php($card = 'block min-h-11 rounded-xl bg-white p-4 shadow-sm ring-1 ring-slate-200 hover:ring-buza-blue')
    <div class="mt-3 grid grid-cols-1 gap-3 sm:grid-cols-2">
        <a href="{{ route('gestion.home', $query) }}" class="{{ $card }}">
            <p class="font-semibold text-buza-blue">Ingresos</p>
            <p class="mt-1 text-sm text-slate-600">Órdenes, helados, promedios, efectivo y tarjeta, por día.</p>
        </a>
        <a href="{{ route('admin.reports.products', $query) }}" class="{{ $card }}">
            <p class="font-semibold text-buza-blue">Productos y toppings</p>
            <p class="mt-1 text-sm text-slate-600">Por producto, tamaño y modalidad; top de toppings y por categoría.</p>
        </a>
        <a href="{{ route('admin.reports.discounts', $query) }}" class="{{ $card }}">
            <p class="font-semibold text-buza-blue">Descuentos y anulaciones</p>
            <p class="mt-1 text-sm text-slate-600">Por usuario y motivo; anulaciones y cuántas fueron después del cierre.</p>
        </a>
        <a href="{{ route('admin.cash-sessions.index', $query) }}" class="{{ $card }}">
            <p class="font-semibold text-buza-blue">Cajas</p>
            <p class="mt-1 text-sm text-slate-600">Cortes con faltantes, sobrantes y ajustados.</p>
        </a>
    </div>

    <section class="mt-6 rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-200 sm:p-5">
        <h2 class="text-lg font-semibold text-slate-900">Exportar a CSV</h2>
        <p class="mt-1 text-sm text-slate-600">Del {{ $from->format('d/m/Y') }} al {{ $to->format('d/m/Y') }}, {{ $branchId ? $branches->firstWhere('id', $branchId)?->name : 'todas las sucursales' }}. Se abre en Excel.</p>
        <div class="mt-3 flex flex-col gap-2 sm:flex-row">
            @foreach ($types as $type => $label)
                <a href="{{ route('admin.reports.export', [...$query, 'tipo' => $type]) }}" class="inline-flex min-h-11 items-center justify-center rounded-lg border border-buza-blue px-5 text-base font-semibold text-buza-blue hover:bg-buza-blue/10">{{ $label }}</a>
            @endforeach
        </div>
    </section>
@endsection
