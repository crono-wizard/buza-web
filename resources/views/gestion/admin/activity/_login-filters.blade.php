@include('gestion.admin.activity._user-filter')
<div>
    <label for="event" class="block text-base font-medium text-slate-700">Evento</label>
    <select id="event" name="event" class="{{ $field }}">
        <option value="">Todos</option>
        @foreach ($events as $option)
            <option value="{{ $option->value }}" @selected($event === $option)>{{ $option->label() }}</option>
        @endforeach
    </select>
</div>
