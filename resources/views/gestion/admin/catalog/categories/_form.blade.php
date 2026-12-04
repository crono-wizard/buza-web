{{-- CAT-07. The kind is not edited: new categories are priced per product. --}}
<div class="space-y-6 rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-200 sm:p-6">
    <div class="grid gap-5 sm:grid-cols-2">
        <x-form.input name="name" label="Nombre" :value="old('name', $category->name)" required maxlength="60" />
        <x-form.input name="sort_order" label="Orden" type="number" min="0" max="65535" :value="old('sort_order', $category->sort_order)" required />
    </div>

    <x-form.checkbox name="is_active" label="Activa (sus productos aparecen en el punto de venta)" :checked="$category->is_active" />

    <x-admin.form-actions cancel-route="admin.categories.index" />
</div>
