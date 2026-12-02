@extends('layouts.gestion')

@section('title', 'Restablecer contraseña · BUZA Gestión')

@section('content')
    <x-auth-card title="Restablecer contraseña">
        <form method="POST" action="{{ route('password.update') }}" class="space-y-5">
            @csrf
            <input type="hidden" name="token" value="{{ $request->route('token') }}">

            <x-form.input name="email" label="Correo" type="email" autocomplete="email"
                autocapitalize="none" spellcheck="false" :value="old('email', $request->query('email'))" required />

            <x-form.input name="password" label="Contraseña nueva" type="password"
                autocomplete="new-password" minlength="10" required autofocus />
            <p class="-mt-3 text-sm text-slate-600">Mínimo 10 caracteres.</p>

            <x-form.input name="password_confirmation" label="Confirmar contraseña nueva" type="password"
                autocomplete="new-password" required />

            <x-form.button>Guardar contraseña</x-form.button>
        </form>

        <div class="mt-6 text-center">
            <a href="{{ route('login') }}" class="inline-block px-4 py-3 text-base font-medium text-slate-600 underline hover:text-slate-900">
                Volver a iniciar sesión
            </a>
        </div>
    </x-auth-card>
@endsection
