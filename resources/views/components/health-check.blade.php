<div x-data="healthCheck" class="mt-6 flex items-center gap-4">
    <button type="button" x-on:click="check"
            class="rounded-lg bg-slate-800 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700">
        Verificar Alpine
    </button>
    <span x-text="statusText" class="text-sm text-slate-600">Sin verificar</span>
</div>
