<div>
    <label for="user_id" class="block text-base font-medium text-slate-700">Usuario</label>
    <select id="user_id" name="user_id" class="{{ $field }}">
        <option value="">Todos</option>
        @foreach ($users as $option)
            <option value="{{ $option->id }}" @selected($userId === $option->id)>{{ $option->name }} ({{ $option->username }})</option>
        @endforeach
    </select>
</div>
