{{-- Print with this device's driver (TIC-03..05): POST to $url, then browser dialog or RawBT. --}}
@props(['url', 'job', 'label' => 'Imprimir', 'primary' => true])

<div x-data="printButton" data-url="{{ $url }}" data-job="{{ $job }}" data-csrf="{{ csrf_token() }}" data-label="{{ $label }}"
    {{ $attributes->class('inline-flex flex-col items-end gap-1') }}>
    <button type="button" x-on:click="print" x-bind:disabled="printing" x-text="buttonText"
        @class([
            'inline-flex min-h-11 items-center rounded-lg px-5 text-base disabled:opacity-60',
            'bg-buza-blue font-semibold text-white hover:bg-buza-blue/90' => $primary,
            'border border-slate-300 bg-white font-medium text-slate-700 hover:bg-slate-50' => ! $primary,
        ])>{{ $label }}</button>
    <p x-show="hasError" x-cloak x-text="error" class="max-w-xs text-right text-sm text-red-700" role="alert"></p>
</div>
