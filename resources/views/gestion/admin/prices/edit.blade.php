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
        Valen para todas las sucursales que no tengan precio propio. Los incluidos son iguales en todas. Los precios se capturan aquí; ninguno viene de fábrica.
        Cambiar un precio no modifica las ventas ya registradas.
    </p>

    @if ($errors->any())
        <p class="mt-6 rounded-lg bg-red-50 px-4 py-3 text-base text-red-800" role="alert">Revisa los precios marcados: {{ $errors->first() }}</p>
    @endif

    <form method="POST" action="{{ route('admin.prices.update') }}" class="mt-6 space-y-6" x-data="basePricesForm" x-on:submit="confirmRemovals"
        data-confirm="Dejarás de vender algunas modalidades y se borrarán sus precios propios por sucursal. ¿Continuar?">
        @csrf
        @method('PUT')

        <section class="overflow-x-auto rounded-2xl bg-white shadow-sm ring-1 ring-slate-200" aria-labelledby="matriz">
            <h2 id="matriz" class="px-5 pt-5 text-lg font-semibold text-slate-900">Tamaño y modalidad</h2>
            <p class="px-5 pt-1 text-sm text-slate-600">Desmarca "Se vende" en las modalidades que un tamaño no tiene (por ejemplo, un cono sin Sanísimos). Quitarla borra también los precios propios de las sucursales.</p>
            <table class="mt-3 w-full text-left text-base">
                <thead class="border-b border-slate-200 text-sm text-slate-600">
                    <tr>
                        <th class="{{ $cell }}">Tamaño</th>
                        <th class="{{ $cell }}">Modalidad</th>
                        <th class="{{ $cell }}">Se vende</th>
                        <th class="{{ $cell }}">Precio</th>
                        <th class="{{ $cell }}">Incluidos</th>
                        <th class="{{ $cell }}">Sucursales con precio propio</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($sizes as $size)
                        @foreach (\App\Enums\ToppingMode::cases() as $mode)
                            @php($price = $size->priceFor($mode))
                            @php($key = $price ? "size_prices.{$price->id}" : "new_prices.{$size->id}.{$mode->value}")
                            @php($name = $price ? "size_prices[{$price->id}]" : "new_prices[{$size->id}][{$mode->value}]")
                            <tr @class(['border-b border-slate-100', 'bg-slate-50 text-slate-500' => ! $price])>
                                <td class="{{ $cell }} font-semibold text-slate-900">
                                    {{ $size->name }}
                                    @unless ($size->is_active) <x-admin.inactive-badge /> @endunless
                                </td>
                                <td class="{{ $cell }}">{{ $mode->label() }}</td>
                                <td class="{{ $cell }}">
                                    <label class="flex min-h-11 items-center gap-2 text-sm text-slate-700">
                                        <input type="hidden" name="{{ $name }}[sold]" value="0">
                                        <input type="checkbox" name="{{ $name }}[sold]" value="1" @checked(old("{$key}.sold", (bool) $price))
                                            @if ($price) data-was-sold @endif
                                            aria-label="Se vende {{ $size->name }} {{ $mode->label() }}"
                                            class="size-5 rounded border-slate-300 text-buza-blue focus:ring-buza-blue">
                                        Se vende
                                    </label>
                                </td>
                                <td class="{{ $cell }}">
                                    <input name="{{ $name }}[price]" inputmode="decimal"
                                        aria-label="Precio {{ $size->name }} {{ $mode->label() }}"
                                        value="{{ old("{$key}.price", $price?->price) }}"
                                        @class([$field, 'border-red-500' => $errors->has("{$key}.price")])>
                                </td>
                                <td class="{{ $cell }}">
                                    @if ($mode->allowsToppings())
                                        <input type="number" name="{{ $name }}[included_toppings]" min="0"
                                            max="{{ \App\Http\Requests\Admin\PriceRules::MAX_INCLUDED }}"
                                            aria-label="Incluidos {{ $size->name }} {{ $mode->label() }}"
                                            value="{{ old("{$key}.included_toppings", $price?->included_toppings) }}"
                                            @class([$field, 'border-red-500' => $errors->has("{$key}.included_toppings")])>
                                    @else
                                        <span class="text-slate-500">0</span>
                                    @endif
                                </td>
                                <td class="{{ $cell }} text-slate-600">{{ $price ? ($sizeOverrides[$price->id] ?? 0) : '—' }}</td>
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

        <section class="overflow-x-auto rounded-2xl bg-white shadow-sm ring-1 ring-slate-200" aria-labelledby="productos">
            <h2 id="productos" class="px-5 pt-5 text-lg font-semibold text-slate-900">Productos con precio fijo</h2>
            <p class="px-5 pt-1 text-sm text-slate-600">Vacío = sin precio: no se puede vender en las sucursales que no tengan precio propio.</p>
            <table class="mt-3 w-full text-left text-base">
                <thead class="border-b border-slate-200 text-sm text-slate-600">
                    <tr>
                        <th class="{{ $cell }}">Producto</th>
                        <th class="{{ $cell }}">Precio base</th>
                        <th class="{{ $cell }}">Sucursales con precio propio</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($products as $product)
                        <tr class="border-b border-slate-100">
                            <td class="{{ $cell }} font-semibold text-slate-900">
                                {{ $product->category->name }} · {{ $product->name }}
                                @unless ($product->is_active) <x-admin.inactive-badge /> @endunless
                                @if ($product->price === null)
                                    <span class="ml-1 rounded-full bg-amber-100 px-2 py-0.5 text-xs font-semibold text-amber-900">Sin precio</span>
                                @endif
                            </td>
                            <td class="{{ $cell }}">
                                <input name="product_prices[{{ $product->id }}]" inputmode="decimal" placeholder="Sin precio"
                                    aria-label="Precio base {{ $product->category->name }} {{ $product->name }}"
                                    value="{{ old("product_prices.{$product->id}", $product->price) }}"
                                    @class([$field, 'border-red-500' => $errors->has("product_prices.{$product->id}")])>
                            </td>
                            <td class="{{ $cell }} text-slate-600">{{ $productOverrides[$product->id] ?? 0 }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="3" class="{{ $cell }} text-slate-600">No hay productos de precio fijo. Agrégalos en Productos.</td></tr>
                    @endforelse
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
                            @if ($row['disabled'] ?? false)
                                <span class="text-sm text-slate-600">Sin precio base: captúralo para poder aplicarlo.</span>
                            @else
                                <button type="submit" class="{{ $secondary }}">Aplicar precio base a todas</button>
                            @endif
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
