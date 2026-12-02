@extends('layouts.gestion')

@section('title', 'Iniciar sesión · BUZA Gestión')

@section('content')
    <x-auth-card title="Iniciar sesión">
        <form method="POST" action="{{ route('login') }}" class="space-y-5">
            @csrf

            <x-form.input name="username" label="Usuario" autocomplete="username"
                autocapitalize="none" autocorrect="off" spellcheck="false" required autofocus />

            <x-form.input name="password" label="Contraseña" type="password"
                autocomplete="current-password" required />

            <x-form.button>Entrar</x-form.button>
        </form>

        <div class="mt-6 text-center">
            <a href="{{ route('password.request') }}" class="inline-block px-4 py-3 text-base font-medium text-slate-600 underline hover:text-slate-900">
                ¿Olvidaste tu contraseña?
            </a>
        </div>
    </x-auth-card>
@endsection
