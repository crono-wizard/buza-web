@extends('layouts.app')

@section('title', 'Productos · BUZA Gestión')

@section('page')
    <x-admin.list-header title="Productos" create-route="admin.products.create" create-label="Nuevo producto" />
    <p class="mt-2 text-base text-slate-600">Tipos de helado. No cambian el precio: el precio depende del tamaño y los toppings.</p>

    <ul class="mt-6 space-y-3">
        @forelse ($products as $product)
            <li class="flex flex-wrap items-center justify-between gap-4 rounded-xl bg-white p-5 shadow-sm ring-1 ring-slate-200">
                <div>
                    <p class="text-lg font-semibold text-slate-900">
                        {{ $product->name }}
                        @unless ($product->is_active) <x-admin.inactive-badge /> @endunless
                    </p>
                    <p class="mt-1 text-sm text-slate-600">
                        Orden {{ $product->sort_order }} · {{ $product->show_on_website ? 'Visible en el sitio' : 'No visible en el sitio' }}
                    </p>
                </div>
                <x-admin.edit-link :href="route('admin.products.edit', $product)" />
            </li>
        @empty
            <li class="rounded-xl bg-white p-5 text-slate-600 ring-1 ring-slate-200">No hay productos.</li>
        @endforelse
    </ul>
@endsection
