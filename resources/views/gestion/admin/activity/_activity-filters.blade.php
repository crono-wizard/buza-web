@include('gestion.admin.activity._user-filter')
<div>
    <label for="entity" class="block text-base font-medium text-slate-700">Entidad</label>
    <select id="entity" name="entity" class="{{ $field }}">
        <option value="">Todas</option>
        @foreach ($entities as $value => $label)
            <option value="{{ $value }}" @selected($entity === $value)>{{ $label }}</option>
        @endforeach
    </select>
</div>
<div>
    <label for="action" class="block text-base font-medium text-slate-700">Acción</label>
    <select id="action" name="action" class="{{ $field }}">
        <option value="">Todas</option>
        @foreach ($actions as $option)
            <option value="{{ $option->value }}" @selected($action === $option)>{{ $option->label() }}</option>
        @endforeach
    </select>
</div>
