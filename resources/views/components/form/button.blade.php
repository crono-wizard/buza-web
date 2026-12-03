<button {{ $attributes->merge([
    'type' => 'submit',
    'class' => 'w-full rounded-lg bg-buza-blue px-4 py-3 text-lg font-semibold text-white hover:bg-buza-blue/90 focus:outline-none focus:ring-2 focus:ring-buza-blue focus:ring-offset-2',
]) }}>
    {{ $slot }}
</button>
