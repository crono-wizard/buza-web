@extends('layouts.gestion')

@section('title', 'Confirmar contraseña · BUZA Gestión')

@section('content')
    <x-auth-card title="Confirmar contraseña">
        <p class="mb-5 text-base text-slate-600">
            Por seguridad, escribe tu contraseña para continuar.
        </p>

        <form method="POST" action="{{ route('password.confirm.store') }}" class="space-y-5">
            @csrf

            <x-form.input name="password" label="Contraseña" type="password"
                autocomplete="current-password" required autofocus />

            <x-form.button>Confirmar</x-form.button>
        </form>

        <div class="mt-6 text-center">
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="px-4 py-3 text-base font-medium text-slate-600 underline hover:text-slate-900">
                    Cerrar sesión
                </button>
            </form>
        </div>
    </x-auth-card>
@endsection
