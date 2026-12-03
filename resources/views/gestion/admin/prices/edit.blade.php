@extends('layouts.app')

@section('title', 'Precios · BUZA Gestión')

@php
    $field = 'block w-full min-w-24 rounded-lg border border-slate-300 bg-white px-3 py-2 text-lg text-slate-900 focus:outline-none focus:ring-2 focus:ring-buza-blue';
    $cell = 'px-3 py-3 align-middle';
    $secondary = 'inline-flex min-h-11 items-center rounded-lg border border-slate-300 px-4 text-base font-medium text-slate-700 hover:bg-slate-50';
@endphp

@section('page')
    <h1 class="text-2xl font-semibold text-slate-900">Precios base</h1>
    <p class="mt-2 text-base text-slate-600">
        Valen para todas las sucursales que no tengan precio propio. Los incluidos son iguales en todas.
        Cambiar un precio no modifica las ventas ya registradas.
    </p>

    @if ($errors->any())
        <p class="mt-6 rounded-lg bg-red-50 px-4 py-3 text-base text-red-800" role="alert">Revisa los precios marcados: {{ $errors->first() }}</p>
    @endif

    <form method="POST" action="{{ route('admin.prices.update') }}" class="mt-6 space-y-6">
        @csrf
        @method('PUT')

        <section class="overflow-x-auto rounded-2xl bg-white shadow-sm ring-1 ring-slate-200" aria-labelledby="matriz">
            <h2 id="matriz" class="px-5 pt-5 text-lg font-semibold text-slate-900">Tamaño y modalidad</h2>
            <table class="mt-3 w-full text-left text-base">
                <thead class="border-b border-slate-200 text-sm text-slate-600">
                    <tr>
                        <th class="{{ $cell }}">Tamaño</th>
                        <th class="{{ $cell }}">Modalidad</th>
                        <th class="{{ $cell }}">Precio</th>
                        <th class="{{ $cell }}">Incluidos</th>
                        <th class="{{ $cell }}">Sucursales con precio propio</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($sizes as $size)
                        @foreach (\App\Enums\ToppingMode::cases() as $mode)
                            @php($price = $size->priceFor($mode))
                            @continue(! $price)
                            <tr class="border-b border-slate-100">
                                <td class="{{ $cell }} font-semibold text-slate-900">
                                    {{ $size->name }}
                                    @unless ($size->is_active) <x-admin.inactive-badge /> @endunless
                                </td>
                                <td class="{{ $cell }}">{{ $mode->label() }}</td>
                                <td class="{{ $cell }}">
                                    <input name="size_prices[{{ $price->id }}][price]" inputmode="decimal" required
                                        aria-label="Precio {{ $size->name }} {{ $mode->label() }}"
                                        value="{{ old("size_prices.{$price->id}.price", $price->price) }}"
                                        @class([$field, 'border-red-500' => $errors->has("size_prices.{$price->id}.price")])>
                                </td>
                                <td class="{{ $cell }}">
                                    @if ($mode->allowsToppings())
                                        <input type="number" name="size_prices[{{ $price->id }}][included_toppings]" min="0"
                                            max="{{ \App\Http\Requests\Admin\PriceRules::MAX_INCLUDED }}" required
                                            aria-label="Incluidos {{ $size->name }} {{ $mode->label() }}"
                                            value="{{ old("size_prices.{$price->id}.included_toppings", $price->included_toppings) }}"
                                            @class([$field, 'border-red-500' => $errors->has("size_prices.{$price->id}.included_toppings")])>
                                    @else
                                        <span class="text-slate-500">0</span>
                                    @endif
                                </td>
                                <td class="{{ $cell }} text-slate-600">{{ $sizeOverrides[$price->id] ?? 0 }}</td>
                            </tr>
                        @endforeach
                    @endforeach
                </tbody>
            </table>
        </section>

        <section class="overflow-x-auto rounded-2xl bg-white shadow-sm ring-1 ring-slate-200" aria-labelledby="extras">
            <h2 id="extras" class="px-5 pt-5 text-lg font-semibold text-slate-900">Extras por categoría de topping</h2>
            <table class="mt-3 w-full text-left text-base">
                <thead class="border-b border-slate-200 text-sm text-slate-600">
                    <tr>
                        <th class="{{ $cell }}">Categoría</th>
                        <th class="{{ $cell }}">Precio del extra</th>
                        <th class="{{ $cell }}">Sucursales con precio propio</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($categories as $category)
                        <tr class="border-b border-slate-100">
                            <td class="{{ $cell }}">
                                <input name="categories[{{ $category->id }}][name]" required maxlength="40"
                                    aria-label="Nombre de la categoría {{ $category->code }}"
                                    value="{{ old("categories.{$category->id}.name", $category->name) }}"
                                    @class([$field, 'border-red-500' => $errors->has("categories.{$category->id}.name")])>
                            </td>
                            <td class="{{ $cell }}">
                                <input name="categories[{{ $category->id }}][extra_price]" inputmode="decimal" required
                                    aria-label="Precio del extra {{ $category->name }}"
                                    value="{{ old("categories.{$category->id}.extra_price", $category->extra_price) }}"
                                    @class([$field, 'border-red-500' => $errors->has("categories.{$category->id}.extra_price")])>
                            </td>
                            <td class="{{ $cell }} text-slate-600">{{ $extraOverrides[$category->id] ?? 0 }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </section>

        <x-form.button class="w-auto px-8">Guardar precios base</x-form.button>
    </form>

    <section class="mt-8 rounded-2xl bg-white p-6 shadow-sm ring-1 ring-slate-200" aria-labelledby="sucursales">
        <h2 id="sucursales" class="text-lg font-semibold text-slate-900">Precios por sucursal</h2>
        <div class="mt-3 flex flex-wrap gap-2">
            @foreach ($branches as $branch)
                <a href="{{ route('admin.branch-prices.edit', $branch) }}" class="{{ $secondary }}">
                    {{ $branch->name }}
                    @unless ($branch->is_active) <x-admin.inactive-badge label="Inactiva" /> @endunless
                </a>
            @endforeach
        </div>
    </section>

    <section class="mt-6 rounded-2xl bg-white p-6 shadow-sm ring-1 ring-slate-200" aria-labelledby="aplicar">
        <h2 id="aplicar" class="text-lg font-semibold text-slate-900">Aplicar precio base a todas las sucursales</h2>

        @if ($applyRows === [])
            <p class="mt-2 text-base text-slate-600">Ninguna sucursal tiene precios propios: todas usan el precio base.</p>
        @else
            <p class="mt-2 text-base text-slate-600">Quita los precios propios de las sucursales para que vuelvan al precio base.</p>
            <ul class="mt-4 space-y-2">
                @foreach ($applyRows as $row)
                    <li class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-slate-200 px-4 py-2">
                        <span>{{ $row['label'] }} · {{ $row['count'] }} {{ $row['count'] === 1 ? 'sucursal' : 'sucursales' }}</span>
                        <form method="POST" action="{{ route('admin.prices.apply-base') }}" x-data="confirmSubmit" x-on:submit="confirm"
                            data-confirm="¿Aplicar el precio base de {{ $row['label'] }} en todas las sucursales?">
                            @csrf
                            <input type="hidden" name="{{ $row['field'] }}" value="{{ $row['id'] }}">
                            <button type="submit" class="{{ $secondary }}">Aplicar precio base a todas</button>
                        </form>
                    </li>
                @endforeach
            </ul>

            <form method="POST" action="{{ route('admin.prices.apply-base') }}" class="mt-4" x-data="confirmSubmit" x-on:submit="confirm"
                data-confirm="¿Quitar todos los precios propios de todas las sucursales? Todas volverán al precio base.">
                @csrf
                <button type="submit" class="inline-flex min-h-11 items-center rounded-lg border border-red-300 px-5 text-base font-semibold text-red-700 hover:bg-red-50">
                    Aplicar precio base a todos los precios
                </button>
            </form>
        @endif
    </section>
@endsection
