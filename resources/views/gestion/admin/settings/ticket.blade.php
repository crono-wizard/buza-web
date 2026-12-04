@extends('layouts.app')

@section('title', 'Ajustes del ticket · BUZA Gestión')

@section('page')
    @include('gestion.admin.settings._tabs')

    <section class="mx-auto max-w-xl rounded-2xl bg-white p-6 shadow-sm ring-1 ring-slate-200">
        <h1 class="text-xl font-semibold text-slate-900">Ajustes del ticket</h1>

        <form method="POST" action="{{ route('admin.settings.ticket.update') }}" class="mt-6 space-y-6">
            @csrf
            @method('PUT')
            <x-form.input name="footer" label="Mensaje de despedida" maxlength="120" :value="old('footer', $values['footer'])" />
            <x-form.input name="legal_text" label="Leyenda legal" maxlength="120" :value="old('legal_text', $values['legal_text'])" />
            <x-form.input name="business_name" label="Razón social (opcional)" maxlength="120" :value="old('business_name', $values['business_name'])" />
            <x-form.input name="tax_id" label="RFC (opcional)" maxlength="13" :value="old('tax_id', $values['tax_id'])" />
            <p class="text-sm text-slate-600">Se imprimen en el ticket del cliente. Vacío = no se imprime.</p>
            <x-form.button>Guardar</x-form.button>
        </form>
    </section>
@endsection
