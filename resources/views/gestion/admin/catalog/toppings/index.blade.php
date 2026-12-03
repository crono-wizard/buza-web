@extends('layouts.app')

@section('title', 'Toppings · BUZA Gestión')

@section('page')
    <x-admin.list-header title="Toppings" create-route="admin.toppings.create" create-label="Nuevo topping" />

    @php
        $tab = 'inline-flex min-h-11 items-center rounded-lg px-4 text-base font-medium';
    @endphp
    <nav class="mt-4 flex flex-wrap gap-2" aria-label="Filtrar por categoría">
        <a href="{{ route('admin.toppings.index') }}" @class([$tab, 'bg-buza-blue/10 text-buza-blue' => ! $current, 'text-slate-700 hover:bg-slate-100' => $current])>Todos</a>
        @foreach ($categories as $category)
            <a href="{{ route('admin.toppings.index', ['categoria' => $category->code]) }}"
                @class([$tab, 'bg-buza-blue/10 text-buza-blue' => $current?->is($category), 'text-slate-700 hover:bg-slate-100' => ! $current?->is($category)])>{{ $category->name }}</a>
        @endforeach
    </nav>

    <ul class="mt-6 grid gap-3 sm:grid-cols-2">
        @forelse ($toppings as $topping)
            <li class="flex items-center justify-between gap-4 rounded-xl bg-white p-4 shadow-sm ring-1 ring-slate-200">
                <div>
                    <p class="text-lg font-semibold text-slate-900">
                        {{ $topping->name }}
                        @unless ($topping->is_active) <x-admin.inactive-badge /> @endunless
                    </p>
                    <p class="mt-1 text-sm text-slate-600">{{ $topping->categories->pluck('name')->join(' y ') }}</p>
                </div>
                <x-admin.edit-link :href="route('admin.toppings.edit', $topping)" />
            </li>
        @empty
            <li class="rounded-xl bg-white p-5 text-slate-600 ring-1 ring-slate-200">No hay toppings.</li>
        @endforelse
    </ul>
@endsection
