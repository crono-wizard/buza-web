@extends('layouts.gestion')

@section('title', 'Recuperar contraseña · BUZA Gestión')

@section('content')
    <x-auth-card title="Recuperar contraseña">
        <p class="mb-5 text-base text-slate-600">
            Solo para administradores: escribe tu correo y te enviaremos un enlace para restablecer la contraseña.
            Si eres staff, pídele a un administrador que te asigne una contraseña temporal.
        </p>

        <form method="POST" action="{{ route('password.email') }}" class="space-y-5">
            @csrf

            <x-form.input name="email" label="Correo" type="email" autocomplete="email"
                autocapitalize="none" spellcheck="false" required autofocus />

            <x-form.button>Enviar enlace</x-form.button>
        </form>

        <div class="mt-6 text-center">
            <a href="{{ route('login') }}" class="inline-block px-4 py-3 text-base font-medium text-slate-600 underline hover:text-slate-900">
                Volver a iniciar sesión
            </a>
        </div>
    </x-auth-card>
@endsection
