@extends('layouts.app')

@section('title', 'Productos · Reportes · BUZA Gestión')

@section('page')
    <h1 class="text-2xl font-semibold text-slate-900">Productos y toppings</h1>

    @include('gestion.admin.reports._tabs')

    @include('gestion.admin._filters', ['action' => route('admin.reports.products'), 'includeLegacy' => $includeLegacy])

    <p class="mt-4 text-base text-slate-700">
        <span class="font-semibold tabular-nums">{{ $pieces }}</span> piezas vendidas en el periodo,
        <span class="font-semibold tabular-nums">{{ $items }}</span> de ellas helados.
    </p>

    <div class="lg:grid lg:grid-cols-2 lg:gap-4">
        @include('gestion.admin.reports._distribution', ['title' => 'Por categoría', 'rows' => $product_categories])
        @include('gestion.admin.reports._distribution', ['title' => 'Por producto', 'rows' => $products])
    </div>

    <div class="lg:grid lg:grid-cols-2 lg:gap-4">
        @include('gestion.admin.reports._distribution', ['title' => 'Helados por tamaño', 'rows' => $sizes])
        @include('gestion.admin.reports._distribution', ['title' => 'Helados por modalidad', 'rows' => $modes])
    </div>

    @include('gestion.admin.reports._toppings', ['title' => 'Por categoría de topping', 'rows' => $categories])
    @include('gestion.admin.reports._toppings', ['title' => 'Top de toppings', 'rows' => $toppings])
@endsection
