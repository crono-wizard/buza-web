@extends('layouts.app')

@section('title', 'Ajustes del punto de venta · BUZA Gestión')

@section('page')
    @include('gestion.admin.settings._tabs')

    <section class="mx-auto max-w-xl rounded-2xl bg-white p-6 shadow-sm ring-1 ring-slate-200">
        <h1 class="text-xl font-semibold text-slate-900">Ajustes del punto de venta</h1>

        <form method="POST" action="{{ route('admin.settings.pos.update') }}" class="mt-6 space-y-6">
            @csrf
            @method('PUT')
            <x-form.input name="discount_max_percent" label="Tope de descuento para staff (% del subtotal)" inputmode="numeric"
                :value="old('discount_max_percent', $discountMaxPercent)" />
            <p class="text-sm text-slate-600">Vacío = sin tope. El admin no tiene tope. Todo descuento lleva motivo y aparece en el corte.</p>
            <x-form.button>Guardar</x-form.button>
        </form>
    </section>
@endsection
