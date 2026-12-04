{{-- ANU-01: void form with required reason. --}}
<section class="mt-6 rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200">
    <h2 class="text-lg font-semibold text-slate-900">Anular venta</h2>
    <p class="mt-1 text-sm text-slate-600">La venta no se borra: queda como anulada y no suma en el corte. El folio no se reutiliza.</p>
    <form method="POST" action="{{ $action }}" class="mt-4 space-y-4"
        x-data="confirmSubmit" x-on:submit="confirm" data-confirm="¿Anular la venta {{ $sale->folio }}?">
        @csrf
        <x-form.input name="void_reason" label="Motivo" maxlength="255" required />
        <button type="submit" class="w-full rounded-lg bg-red-700 px-4 py-3 text-lg font-semibold text-white hover:bg-red-800">Anular venta</button>
    </form>
</section>
