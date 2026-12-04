@extends('layouts.app')

@section('title', 'Categorías · BUZA Gestión')

@section('page')
    <x-admin.list-header title="Categorías" create-route="admin.categories.create" create-label="Nueva categoría" />
    <p class="mt-2 text-base text-slate-600">Pestañas del punto de venta. Helados se vende por tamaño y toppings; las demás, por pieza con precio propio.</p>

    <ul class="mt-6 space-y-3">
        @foreach ($categories as $category)
            <li class="flex flex-wrap items-center justify-between gap-4 rounded-xl bg-white p-4 shadow-sm ring-1 ring-slate-200 sm:p-5">
                <div class="min-w-0">
                    <p class="text-lg font-semibold break-words text-slate-900">
                        {{ $category->name }}
                        @unless ($category->is_active) <x-admin.inactive-badge /> @endunless
                    </p>
                    <p class="mt-1 text-sm text-slate-600">
                        {{ $category->isIceCream() ? 'Por tamaño y toppings' : 'Precio por producto' }} · Orden {{ $category->sort_order }} · {{ $category->products_count }} {{ $category->products_count === 1 ? 'producto' : 'productos' }}
                    </p>
                </div>
                <x-admin.edit-link :href="route('admin.categories.edit', $category)" />
            </li>
        @endforeach
    </ul>
@endsection
