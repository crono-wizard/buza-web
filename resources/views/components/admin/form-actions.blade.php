{{-- Save / cancel buttons of an admin form. --}}
@props(['cancelRoute'])

<div class="flex flex-wrap gap-3">
    <x-form.button class="w-auto px-8">Guardar</x-form.button>
    <a href="{{ route($cancelRoute) }}"
        class="inline-flex min-h-11 items-center rounded-lg border border-slate-300 px-6 text-base font-medium text-slate-700 hover:bg-slate-50">
        Cancelar
    </a>
</div>
