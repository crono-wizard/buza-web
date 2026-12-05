@extends('layouts.gestion')

@section('title', 'Cambiar contraseña · BUZA Gestión')

@section('content')
    @php($minLength = auth()->user()->role->minPasswordLength())
    <x-auth-card title="Cambiar contraseña">
        @if (auth()->user()->must_change_password)
            <p class="mb-5 rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-900">
                Tu contraseña es temporal. Debes cambiarla antes de continuar.
            </p>
        @endif

        <form method="POST" action="{{ route('user-password.update') }}" class="space-y-5">
            @csrf
            @method('PUT')

            <x-form.input name="current_password" label="Contraseña actual" type="password"
                autocomplete="current-password" required autofocus />

            <x-form.input name="password" label="Contraseña nueva" type="password"
                autocomplete="new-password" :minlength="$minLength" required />
            <p class="-mt-3 text-sm text-slate-600">Mínimo {{ $minLength }} caracteres.</p>

            <x-form.input name="password_confirmation" label="Confirmar contraseña nueva" type="password"
                autocomplete="new-password" required />

            <x-form.button>Guardar contraseña</x-form.button>
        </form>

        <div class="mt-6 text-center">
            @if (auth()->user()->must_change_password)
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="px-4 py-3 text-base font-medium text-slate-600 underline hover:text-slate-900">
                        Cerrar sesión
                    </button>
                </form>
            @else
                <a href="{{ route('gestion.home') }}" class="inline-block px-4 py-3 text-base font-medium text-slate-600 underline hover:text-slate-900">
                    Volver al inicio
                </a>
            @endif
        </div>
    </x-auth-card>
@endsection
