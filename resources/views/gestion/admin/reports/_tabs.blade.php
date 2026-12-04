@php($tab = 'inline-flex min-h-11 items-center rounded-lg px-4 text-base font-medium')
<nav class="mt-4 flex flex-wrap gap-2" aria-label="Reportes">
    @foreach (['admin.reports.index' => 'Resumen', 'admin.reports.products' => 'Productos', 'admin.reports.discounts' => 'Descuentos'] as $name => $label)
        <a href="{{ route($name, $query) }}" @class([$tab, 'bg-buza-blue text-white' => request()->routeIs($name), 'text-slate-700 hover:bg-slate-100' => ! request()->routeIs($name)])>{{ $label }}</a>
    @endforeach
</nav>
