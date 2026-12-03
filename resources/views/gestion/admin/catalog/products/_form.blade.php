{{-- CAT-01. The picture is managed with the public site module. --}}
<div class="space-y-6 rounded-2xl bg-white p-6 shadow-sm ring-1 ring-slate-200">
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

    <div>
        <x-form.checkbox name="is_active" label="Activo (disponible en el punto de venta)" :checked="$product->is_active" />
        <x-form.checkbox name="show_on_website" label="Mostrar en el sitio" :checked="$product->show_on_website" />
    </div>

    <x-admin.form-actions cancel-route="admin.products.index" />
</div>
