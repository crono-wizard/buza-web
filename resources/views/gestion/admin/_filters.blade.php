{{-- Date range and branch filter (GET). $action, $from, $to, $branchId, $branches; optional $extra: view with more fields;
     optional $includeLegacy: REP-06 checkbox (hidden 0 + checkbox 1, on by default). Stacked on phones. --}}
@php($field = 'mt-2 block min-h-11 w-full rounded-lg border border-slate-300 px-3 text-base')
<form method="GET" action="{{ $action }}" class="mt-6 grid grid-cols-1 gap-4 rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-200 sm:flex sm:flex-wrap sm:items-end sm:p-5">
    <div class="grid grid-cols-2 gap-3 sm:contents">
        <div>
            <label for="from" class="block text-base font-medium text-slate-700">Desde</label>
            <input id="from" name="from" type="date" value="{{ $from->toDateString() }}" class="{{ $field }}">
        </div>
        <div>
            <label for="to" class="block text-base font-medium text-slate-700">Hasta</label>
            <input id="to" name="to" type="date" value="{{ $to->toDateString() }}" class="{{ $field }}">
        </div>
    </div>
    <div>
        <label for="branch_id" class="block text-base font-medium text-slate-700">Sucursal</label>
        <select id="branch_id" name="branch_id" class="{{ $field }}">
            <option value="">Todas</option>
            @foreach ($branches as $branch)
                <option value="{{ $branch->id }}" @selected($branchId === $branch->id)>{{ $branch->name }}</option>
            @endforeach
        </select>
    </div>
    @isset($includeLegacy)
        <label class="flex min-h-11 items-center gap-3 text-base text-slate-700">
            <input type="hidden" name="include_legacy" value="0">
            <input type="checkbox" name="include_legacy" value="1" @checked($includeLegacy)
                class="size-5 rounded border-slate-300 text-buza-blue focus:ring-buza-blue">
            Incluir ventas legacy
        </label>
    @endisset
    @isset($extra)
        @include($extra, ['field' => $field])
    @endisset
    <button type="submit" class="inline-flex min-h-11 items-center justify-center rounded-lg bg-buza-blue px-5 text-base font-semibold text-white">Ver</button>
    @if ($errors->any())
        <p class="text-sm text-red-700 sm:w-full">{{ $errors->first() }}</p>
    @endif
</form>
