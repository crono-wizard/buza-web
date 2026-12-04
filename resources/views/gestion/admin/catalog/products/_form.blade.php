{{-- CAT-01, CAT-08, CAT-09. The price is captured in /admin/precios; the picture with the public site module. --}}
@php($select = 'mt-2 block min-h-11 w-full rounded-lg border border-slate-300 bg-white px-4 text-lg text-slate-900 focus:outline-none focus:ring-2 focus:ring-buza-blue')
@php($kindLocked = $product->exists)
<div class="space-y-6 rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-200 sm:p-6">
    <div>
        <label for="category_id" class="block text-base font-medium text-slate-700">Categoría</label>
        <select id="category_id" name="category_id" class="{{ $select }}">
            @foreach ($categories as $option)
                @continue($kindLocked && $option->isIceCream() !== $product->category->isIceCream())
                <option value="{{ $option->id }}" @selected((int) old('category_id', $product->category_id) === $option->id)>{{ $option->name }}</option>
            @endforeach
        </select>
        @error('category_id') <p class="mt-2 text-sm text-red-700">{{ $message }}</p> @enderror
        @if ($product->category?->isIceCream())
            <p class="mt-2 text-sm text-slate-600">Tipo de helado: el precio lo dan el tamaño y los toppings.</p>
        @else
            <p class="mt-2 text-sm text-slate-600">Se vende por pieza. Su precio se captura en Precios; sin precio no se puede vender.</p>
        @endif
    </div>

    <div class="grid gap-5 sm:grid-cols-2">
        <x-form.input name="name" label="Nombre" :value="old('name', $product->name)" required maxlength="80" />
        <x-form.input name="sort_order" label="Orden" type="number" min="0" max="65535" :value="old('sort_order', $product->sort_order)" required />
    </div>

    <div>
        <label for="description" class="block text-base font-medium text-slate-700">Descripción para el sitio (opcional)</label>
        <textarea id="description" name="description" rows="3" maxlength="2000"
            class="mt-2 block w-full rounded-lg border border-slate-300 bg-white px-4 py-3 text-lg text-slate-900 focus:outline-none focus:ring-2 focus:ring-buza-blue">{{ old('description', $product->description) }}</textarea>
        @error('description') <p class="mt-2 text-sm text-red-700">{{ $message }}</p> @enderror
    </div>

    @include('gestion.admin.catalog._availability', ['item' => $product])

    <div>
        <x-form.checkbox name="is_active" label="Activo (disponible en el punto de venta)" :checked="$product->is_active" />
        <x-form.checkbox name="show_on_website" label="Mostrar en el sitio" :checked="$product->show_on_website" />
    </div>

    <x-admin.form-actions cancel-route="admin.products.index" />
</div>
