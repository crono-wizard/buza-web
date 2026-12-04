@extends('layouts.app')

@section('title', 'Productos · BUZA Gestión')

@section('page')
    <x-admin.list-header title="Productos" create-route="admin.products.create" create-label="Nuevo producto" />
    <p class="mt-2 text-base text-slate-600">Los helados no cambian el precio (depende del tamaño y los toppings). Los demás productos tienen precio propio, que se captura en <a href="{{ route('admin.prices.edit') }}" class="font-semibold text-buza-blue underline">Precios</a>.</p>

    @foreach ($categories as $category)
        <section class="mt-6">
            <div class="flex flex-wrap items-baseline justify-between gap-2">
                <h2 class="text-lg font-semibold text-slate-900">
                    {{ $category->name }}
                    @unless ($category->is_active) <x-admin.inactive-badge /> @endunless
                </h2>
                <a href="{{ route('admin.products.create', ['categoria' => $category->id]) }}" class="inline-flex min-h-11 items-center text-base font-semibold text-buza-blue underline">Agregar a {{ $category->name }}</a>
            </div>
            <ul class="mt-2 space-y-3">
                @forelse ($category->products as $product)
                    <li class="flex flex-wrap items-center justify-between gap-4 rounded-xl bg-white p-4 shadow-sm ring-1 ring-slate-200 sm:p-5">
                        <div class="min-w-0">
                            <p class="text-lg font-semibold break-words text-slate-900">
                                {{ $product->name }}
                                @unless ($product->is_active) <x-admin.inactive-badge /> @endunless
                                @if (! $category->isIceCream() && $product->price === null)
                                    <span class="ml-1 rounded-full bg-amber-100 px-2 py-0.5 text-xs font-semibold text-amber-900">Sin precio</span>
                                @endif
                            </p>
                            <p class="mt-1 text-sm text-slate-600">
                                @unless ($category->isIceCream())
                                    {{ $product->price === null ? 'Sin precio base' : 'Precio base '.\App\Services\Pricing\Money::display($product->price) }}
                                    @if ($product->branch_prices_count > 0) · precio propio en {{ $product->branch_prices_count }} {{ $product->branch_prices_count === 1 ? 'sucursal' : 'sucursales' }} @endif
                                    ·
                                @endunless
                                {{ $product->all_branches ? 'Todas las sucursales' : 'Solo '.$product->branches->pluck('name')->join(', ') }}
                                · Orden {{ $product->sort_order }} · {{ $product->show_on_website ? 'Visible en el sitio' : 'No visible en el sitio' }}
                            </p>
                        </div>
                        <x-admin.edit-link :href="route('admin.products.edit', $product)" />
                    </li>
                @empty
                    <li class="rounded-xl bg-white p-4 text-slate-600 ring-1 ring-slate-200">Sin productos.</li>
                @endforelse
            </ul>
        </section>
    @endforeach
@endsection
