{{-- Boolean field: the hidden input sends 0 when unchecked. --}}
@props(['name', 'label', 'checked' => false])

<label class="flex min-h-11 items-center gap-3 text-base text-slate-700">
    <input type="hidden" name="{{ $name }}" value="0">
    <input type="checkbox" name="{{ $name }}" value="1" @checked(old($name, $checked))
        class="size-5 rounded border-slate-300 text-buza-blue focus:ring-buza-blue">
    {{ $label }}
</label>
