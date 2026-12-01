@props(['name', 'label', 'type' => 'text'])

<div>
    <label for="{{ $name }}" class="block text-base font-medium text-slate-700">{{ $label }}</label>
    <input id="{{ $name }}" name="{{ $name }}" type="{{ $type }}"
        @if ($type !== 'password') value="{{ old($name) }}" @endif
        @error($name) aria-invalid="true" aria-describedby="{{ $name }}-error" @enderror
        {{ $attributes->class([
            'mt-2 block w-full rounded-lg border bg-white px-4 py-3 text-lg text-slate-900 focus:outline-none focus:ring-2 focus:ring-buza-blue',
            'border-red-500' => $errors->has($name),
            'border-slate-300' => ! $errors->has($name),
        ]) }}>
    @error($name)
        <p id="{{ $name }}-error" class="mt-2 text-sm text-red-700">{{ $message }}</p>
    @enderror
</div>
