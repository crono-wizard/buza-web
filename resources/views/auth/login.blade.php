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
    </x-auth-card>
@endsection
