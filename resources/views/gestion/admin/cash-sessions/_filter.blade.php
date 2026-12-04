<div>
    <label for="filter" class="block text-base font-medium text-slate-700">Mostrar</label>
    <select id="filter" name="filter" class="{{ $field }}">
        <option value="">Todas</option>
        @foreach ($filters as $value => $label)
            <option value="{{ $value }}" @selected($filter === $value)>{{ $label }}</option>
        @endforeach
    </select>
</div>
