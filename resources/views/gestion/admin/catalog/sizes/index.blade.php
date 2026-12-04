@extends('layouts.app')

@section('title', 'Tamaños · BUZA Gestión')

@section('page')
    <x-admin.list-header title="Tamaños" create-route="admin.sizes.create" create-label="Nuevo tamaño" />
    <p class="mt-2 text-base text-slate-600">
        Los precios se cambian en <a href="{{ route('admin.prices.edit') }}" class="font-medium text-buza-blue underline">Precios</a>.
    </p>

    <ul class="mt-6 space-y-3">
        @forelse ($sizes as $size)
            <li class="flex flex-wrap items-center justify-between gap-4 rounded-xl bg-white p-4 shadow-sm ring-1 ring-slate-200 sm:p-5">
                <div class="min-w-0">
                    <p class="text-lg font-semibold break-words text-slate-900">
                        {{ $size->name }}
                        @unless ($size->is_active) <x-admin.inactive-badge /> @endunless
                    </p>
                    <p class="mt-1 text-sm text-slate-600">
                        Orden {{ $size->sort_order }}
                        @foreach (\App\Enums\ToppingMode::cases() as $mode)
                            @if ($price = $size->priceFor($mode))
                                · {{ $mode->label() }} {{ $price->money()->format() }}
                            @endif
                        @endforeach
                        · {{ $size->all_branches ? 'Todas las sucursales' : 'Solo '.$size->branches->pluck('name')->join(', ') }}
                    </p>
                </div>
                <x-admin.edit-link :href="route('admin.sizes.edit', $size)" />
            </li>
        @empty
            <li class="rounded-xl bg-white p-5 text-slate-600 ring-1 ring-slate-200">No hay tamaños.</li>
        @endforelse
    </ul>
@endsection
