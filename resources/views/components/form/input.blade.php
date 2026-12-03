@props(['name', 'label', 'type' => 'text', 'bag' => 'default', 'value' => null])

@php($error = $errors->getBag($bag)->first($name))

<div>
    <label for="{{ $name }}" class="block text-base font-medium text-slate-700">{{ $label }}</label>
    <input id="{{ $name }}" name="{{ $name }}" type="{{ $type }}"
        @if ($type !== 'password') value="{{ $value ?? old($name) }}" @endif
        @if ($error) aria-invalid="true" aria-describedby="{{ $name }}-error" @endif
        {{ $attributes->class([
            'mt-2 block w-full rounded-lg border bg-white px-4 py-3 text-lg text-slate-900 focus:outline-none focus:ring-2 focus:ring-buza-blue',
            'border-red-500' => $error,
            'border-slate-300' => ! $error,
        ]) }}>
    @if ($error)
        <p id="{{ $name }}-error" class="mt-2 text-sm text-red-700">{{ $error }}</p>
    @endif
</div>
