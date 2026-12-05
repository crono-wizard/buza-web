@extends('layouts.app')

@section('title', 'Ajustes de seguridad · BUZA Gestión')

@section('page')
    @include('gestion.admin.settings._tabs')

    <section class="mx-auto max-w-xl rounded-2xl bg-white p-6 shadow-sm ring-1 ring-slate-200">
        <h1 class="text-xl font-semibold text-slate-900">Seguridad</h1>

        <form method="POST" action="{{ route('admin.settings.security.update') }}" class="mt-6 space-y-6">
            @csrf
            @method('PUT')
            <x-form.checkbox name="require_admin_two_factor" label="Exigir verificación en dos pasos a administradores"
                :checked="$requireAdminTwoFactor" />
            <p class="text-sm text-slate-600">
                Activado: un administrador sin verificación en dos pasos solo puede configurarla antes de continuar, y no puede desactivarla.
                Desactivado: es opcional, como para el staff; quien ya la tiene activa la sigue usando al iniciar sesión.
            </p>

            @if ($adminsWithoutTwoFactor->isNotEmpty())
                <p class="rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-900">
                    {{ $adminsWithoutTwoFactor->count() === 1 ? '1 administrador no tiene' : $adminsWithoutTwoFactor->count().' administradores no tienen' }}
                    verificación en dos pasos ({{ $adminsWithoutTwoFactor->join(', ') }}). Si la exiges, en su siguiente acción se les pedirá configurarla.
                </p>
            @endif

            <x-form.button>Guardar</x-form.button>
        </form>
    </section>
@endsection
