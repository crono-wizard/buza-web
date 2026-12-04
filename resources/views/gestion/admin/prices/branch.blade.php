@extends('layouts.app')

@section('title', "Precios de {$branch->name} · BUZA Gestión")

@php
    $field = 'block w-full min-w-24 rounded-lg border bg-white px-3 py-2 text-lg text-slate-900 focus:outline-none focus:ring-2 focus:ring-buza-blue';
    $cell = 'px-3 py-3 align-middle';
@endphp

@section('page')
    <h1 class="text-2xl font-semibold text-slate-900">Precios de {{ $branch->name }}</h1>
    <p class="mt-2 text-base text-slate-600">
        Deja vacío el precio de la sucursal para usar el precio base. Las filas marcadas como
        <span class="rounded-full bg-amber-100 px-2 py-0.5 text-sm font-semibold text-amber-900">Propio</span>
        cobran un precio distinto al base.
    </p>

    @if ($errors->any())
        <p class="mt-6 rounded-lg bg-red-50 px-4 py-3 text-base text-red-800" role="alert">Revisa los precios marcados: {{ $errors->first() }}</p>
    @endif

    <form method="POST" action="{{ route('admin.branch-prices.update', $branch) }}" class="mt-6 space-y-6">
        @csrf
        @method('PUT')

        @foreach ([['Tamaño y modalidad', 'size_prices', $sizeRows, true], ['Extras por categoría', 'extra_prices', $extraRows, false], ['Productos con precio fijo', 'product_prices', $productRows, false]] as [$title, $key, $rows, $withIncluded])
            @continue($rows === [])
            <section class="overflow-x-auto rounded-2xl bg-white shadow-sm ring-1 ring-slate-200">
                <h2 class="px-5 pt-5 text-lg font-semibold text-slate-900">{{ $title }}</h2>
                <table class="mt-3 w-full text-left text-base">
                    <thead class="border-b border-slate-200 text-sm text-slate-600">
                        <tr>
                            <th class="{{ $cell }}">Precio</th>
                            @if ($withIncluded) <th class="{{ $cell }}">Incluidos</th> @endif
                            <th class="{{ $cell }}">Base</th>
                            <th class="{{ $cell }}">Precio de la sucursal</th>
                            <th class="{{ $cell }}">Se cobra</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $row)
                            @php($error = $errors->first("{$key}.{$row->id}"))
                            <tr @class(['border-b border-slate-100', 'bg-amber-50' => $row->differs()])>
                                <td class="{{ $cell }} font-semibold text-slate-900">{{ $row->label }}</td>
                                @if ($withIncluded) <td class="{{ $cell }}">{{ $row->includedToppings }}</td> @endif
                                <td class="{{ $cell }} text-slate-600">{{ $row->base?->format() ?? 'Sin precio' }}</td>
                                <td class="{{ $cell }}">
                                    <input name="{{ $key }}[{{ $row->id }}]" inputmode="decimal" placeholder="{{ $row->base?->toDecimal() ?? 'Sin precio' }}"
                                        aria-label="Precio de la sucursal: {{ $row->label }}"
                                        value="{{ old("{$key}.{$row->id}", $row->override?->toDecimal()) }}"
                                        @class([$field, 'border-red-500' => $error, 'border-slate-300' => ! $error])>
                                    @if ($error) <p class="mt-1 text-sm text-red-700">{{ $error }}</p> @endif
                                </td>
                                <td class="{{ $cell }}">
                                    @if ($row->effective())
                                        <span class="font-semibold text-slate-900">{{ $row->effective()->format() }}</span>
                                    @else
                                        <span class="rounded-full bg-amber-100 px-2 py-0.5 text-sm font-semibold text-amber-900">Sin precio: no se vende</span>
                                    @endif
                                    @if ($row->differs())
                                        <span class="ml-2 rounded-full bg-amber-100 px-2 py-0.5 text-sm font-semibold text-amber-900">Propio</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </section>
        @endforeach

        <div class="flex flex-wrap gap-3">
            <x-form.button class="w-auto px-8">Guardar precios de {{ $branch->name }}</x-form.button>
            <a href="{{ route('admin.prices.edit') }}"
                class="inline-flex min-h-11 items-center rounded-lg border border-slate-300 px-6 text-base font-medium text-slate-700 hover:bg-slate-50">
                Volver a precios base
            </a>
        </div>
    </form>
@endsection
