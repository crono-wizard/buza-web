{{-- Date range and branch filter (GET). $action, $from, $to, $branchId, $branches. --}}
<form method="GET" action="{{ $action }}" class="mt-6 flex flex-wrap items-end gap-4 rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200">
    <div>
        <label for="from" class="block text-base font-medium text-slate-700">Desde</label>
        <input id="from" name="from" type="date" value="{{ $from->toDateString() }}"
            class="mt-2 block min-h-11 rounded-lg border border-slate-300 px-3 text-base">
    </div>
    <div>
        <label for="to" class="block text-base font-medium text-slate-700">Hasta</label>
        <input id="to" name="to" type="date" value="{{ $to->toDateString() }}"
            class="mt-2 block min-h-11 rounded-lg border border-slate-300 px-3 text-base">
    </div>
    <div>
        <label for="branch_id" class="block text-base font-medium text-slate-700">Sucursal</label>
        <select id="branch_id" name="branch_id" class="mt-2 block min-h-11 rounded-lg border border-slate-300 px-3 text-base">
            <option value="">Todas</option>
            @foreach ($branches as $branch)
                <option value="{{ $branch->id }}" @selected($branchId === $branch->id)>{{ $branch->name }}</option>
            @endforeach
        </select>
    </div>
    <button type="submit" class="inline-flex min-h-11 items-center rounded-lg bg-buza-blue px-5 text-base font-semibold text-white">Ver</button>
    @if ($errors->any())
        <p class="w-full text-sm text-red-700">{{ $errors->first() }}</p>
    @endif
</form>
