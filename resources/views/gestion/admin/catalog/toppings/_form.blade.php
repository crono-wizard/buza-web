{{-- CAT-03: one topping, one or both categories. --}}
@php($selected = collect(old('category_ids', $topping->exists ? $topping->categories->pluck('id')->all() : []))->map(fn ($id) => (int) $id))

<div class="space-y-6 rounded-2xl bg-white p-6 shadow-sm ring-1 ring-slate-200">
    <div class="grid gap-5 sm:grid-cols-2">
        <x-form.input name="name" label="Nombre" :value="old('name', $topping->name)" required maxlength="80" />
        <x-form.input name="sort_order" label="Orden" type="number" min="0" max="65535" :value="old('sort_order', $topping->sort_order)" required />
    </div>

    <fieldset>
        <legend class="text-base font-medium text-slate-700">Categorías (una o ambas)</legend>
        <div class="mt-2 grid gap-2 sm:grid-cols-2">
            @foreach ($categories as $category)
                <label class="flex min-h-11 items-center gap-3 rounded-lg border border-slate-200 px-4 text-base text-slate-700">
                    <input type="checkbox" name="category_ids[]" value="{{ $category->id }}" @checked($selected->contains($category->id))
                        class="size-5 rounded border-slate-300 text-buza-blue focus:ring-buza-blue">
                    {{ $category->name }}
                </label>
            @endforeach
        </div>
        @error('category_ids') <p class="mt-2 text-sm text-red-700">{{ $message }}</p> @enderror
        @error('category_ids.*') <p class="mt-2 text-sm text-red-700">{{ $message }}</p> @enderror
    </fieldset>

    <x-form.checkbox name="is_active" label="Activo (disponible en el punto de venta)" :checked="$topping->is_active" />

    <x-admin.form-actions cancel-route="admin.toppings.index" />
</div>
