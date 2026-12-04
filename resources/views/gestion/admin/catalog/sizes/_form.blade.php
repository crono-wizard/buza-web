{{-- CAT-02. A new size brings the base price of each mode it is sold in (PRE-01, P-42); afterwards they live in /admin/precios. --}}
@php($field = 'mt-2 block w-full rounded-lg border border-slate-300 bg-white px-4 py-3 text-lg text-slate-900 focus:outline-none focus:ring-2 focus:ring-buza-blue')

<div class="space-y-6 rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-200 sm:p-6">
    <div class="grid gap-5 sm:grid-cols-2">
        <x-form.input name="name" label="Nombre" :value="old('name', $size->name)" required maxlength="40" />
        <x-form.input name="sort_order" label="Orden" type="number" min="0" max="65535" :value="old('sort_order', $size->sort_order)" required />
    </div>

    @unless ($size->exists)
        <fieldset>
            <legend class="text-base font-medium text-slate-700">Precios base</legend>
            <p class="mt-1 text-sm text-slate-600">Desmarca "Se vende" en las modalidades que este tamaño no tiene (por ejemplo, un cono sin Sanísimos).</p>
            @error('prices') <p class="mt-2 text-sm text-red-700">{{ $message }}</p> @enderror
            <div class="mt-2 grid gap-4 sm:grid-cols-2">
                @foreach (\App\Enums\ToppingMode::cases() as $mode)
                    <div class="rounded-xl border border-slate-200 p-4">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <p class="font-semibold text-slate-900">{{ $mode->label() }}</p>
                            <label class="flex min-h-11 items-center gap-2 text-sm text-slate-700">
                                <input type="hidden" name="prices[{{ $mode->value }}][sold]" value="0">
                                <input type="checkbox" name="prices[{{ $mode->value }}][sold]" value="1" @checked(old("prices.{$mode->value}.sold", true))
                                    class="size-5 rounded border-slate-300 text-buza-blue focus:ring-buza-blue">
                                Se vende
                            </label>
                        </div>
                        <div class="mt-2 grid grid-cols-2 gap-3">
                            <label class="text-sm text-slate-700">Precio
                                <input name="prices[{{ $mode->value }}][price]" inputmode="decimal"
                                    value="{{ old("prices.{$mode->value}.price") }}" class="{{ $field }}">
                            </label>
                            @if ($mode->allowsToppings())
                                <label class="text-sm text-slate-700">Incluidos
                                    <input type="number" name="prices[{{ $mode->value }}][included_toppings]" min="0"
                                        max="{{ \App\Http\Requests\Admin\PriceRules::MAX_INCLUDED }}"
                                        value="{{ old("prices.{$mode->value}.included_toppings", 2) }}" class="{{ $field }}">
                                </label>
                            @endif
                        </div>
                        @foreach (['price', 'included_toppings'] as $part)
                            @error("prices.{$mode->value}.{$part}") <p class="mt-2 text-sm text-red-700">{{ $message }}</p> @enderror
                        @endforeach
                    </div>
                @endforeach
            </div>
        </fieldset>
    @endunless

    @include('gestion.admin.catalog._availability', ['item' => $size])

    <x-form.checkbox name="is_active" label="Activo (disponible en el punto de venta)" :checked="$size->is_active" />

    <x-admin.form-actions cancel-route="admin.sizes.index" />
</div>
