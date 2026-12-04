{{-- CAT-09: where it is sold. $item (Product|Size with all_branches and branches), $branches. --}}
@php($all = (bool) old('all_branches', $item->exists ? $item->all_branches : true))
@php($selected = array_map('intval', old('branch_ids', $item->exists ? $item->branches->pluck('id')->all() : [])))
<fieldset>
    <legend class="text-base font-medium text-slate-700">Sucursales donde se vende</legend>
    <label class="mt-2 flex min-h-11 items-center gap-3 text-base text-slate-700">
        <input type="radio" name="all_branches" value="1" @checked($all) class="size-5 border-slate-300 text-buza-blue focus:ring-buza-blue">
        Todas las sucursales (también las nuevas)
    </label>
    <label class="flex min-h-11 items-center gap-3 text-base text-slate-700">
        <input type="radio" name="all_branches" value="0" @checked(! $all) class="size-5 border-slate-300 text-buza-blue focus:ring-buza-blue">
        Solo en estas:
    </label>
    <div class="ml-8 grid grid-cols-1 gap-1 sm:grid-cols-2">
        @foreach ($branches as $branch)
            <label class="flex min-h-11 items-center gap-3 text-base text-slate-700">
                <input type="checkbox" name="branch_ids[]" value="{{ $branch->id }}" @checked(in_array($branch->id, $selected, true))
                    class="size-5 rounded border-slate-300 text-buza-blue focus:ring-buza-blue">
                {{ $branch->name }}
            </label>
        @endforeach
    </div>
    @error('branch_ids') <p class="mt-2 text-sm text-red-700">{{ $message }}</p> @enderror
</fieldset>
