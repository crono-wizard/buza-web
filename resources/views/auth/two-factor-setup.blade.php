@extends('layouts.gestion')

@section('title', 'Verificación en dos pasos · BUZA Gestión')

@section('content')
    <x-auth-card title="Verificación en dos pasos">
        @if ($state === 'inactive')
            @if ($user->isAdmin())
                <p class="mb-5 rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-900">
                    Los administradores deben activar la verificación en dos pasos antes de continuar.
                </p>
            @endif

            <p class="mb-5 text-base text-slate-600">
                Además de tu contraseña, al iniciar sesión se te pedirá un código de una aplicación de
                autenticación en tu teléfono (por ejemplo Google Authenticator o Microsoft Authenticator).
            </p>

            <form method="POST" action="{{ route('two-factor.enable') }}">
                @csrf
                <x-form.button>Activar</x-form.button>
            </form>
        @elseif ($state === 'pending')
            <ol class="mb-5 list-decimal space-y-2 pl-5 text-base text-slate-600">
                <li>Abre tu aplicación de autenticación y escanea este código QR.</li>
                <li>Escribe el código de 6 dígitos que muestra la aplicación.</li>
            </ol>

            <img src="{{ $qrCode }}" alt="Código QR para la aplicación de autenticación"
                class="mx-auto h-48 w-48 rounded-lg bg-white p-2 ring-1 ring-slate-200">

            <div class="mt-5">
                <p class="text-sm text-slate-600">Si no puedes escanearlo, escribe esta clave en la aplicación:</p>
                <p class="mt-2 rounded-lg bg-slate-100 px-4 py-3 text-center font-mono text-lg tracking-wider text-slate-900 select-all">
                    {{ $secretKey }}
                </p>
            </div>

            <form method="POST" action="{{ route('two-factor.confirm') }}" class="mt-6 space-y-5">
                @csrf

                <x-form.input name="code" label="Código" bag="confirmTwoFactorAuthentication"
                    inputmode="numeric" pattern="[0-9]*" maxlength="6" autocomplete="one-time-code"
                    required autofocus />

                <x-form.button>Confirmar</x-form.button>
            </form>

            @if ($canDisable)
                <form method="POST" action="{{ route('two-factor.disable') }}" class="mt-4 text-center">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="px-4 py-3 text-base font-medium text-slate-600 underline hover:text-slate-900">
                        Cancelar activación
                    </button>
                </form>
            @endif
        @else
            <p class="mb-5 text-base text-slate-600">
                La verificación en dos pasos está activa. Al iniciar sesión se te pedirá el código de tu aplicación.
            </p>

            @if ($recoveryCodes !== [])
                <div class="mb-6 rounded-lg bg-amber-50 px-4 py-4 text-amber-900">
                    <p class="text-sm font-semibold">Guarda estos códigos de recuperación en un lugar seguro.</p>
                    <p class="mt-1 text-sm">
                        Te permiten entrar si pierdes tu teléfono. Cada código sirve una sola vez y no se volverán a mostrar.
                    </p>
                    <ul class="mt-4 grid grid-cols-1 gap-2 font-mono text-base text-slate-900 sm:grid-cols-2">
                        @foreach ($recoveryCodes as $code)
                            <li class="rounded bg-white px-3 py-2 text-center select-all">{{ $code }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <form method="POST" action="{{ route('two-factor.regenerate-recovery-codes') }}">
                @csrf
                <button type="submit"
                    class="w-full rounded-lg border border-slate-300 bg-white px-4 py-3 text-base font-semibold text-slate-700 hover:bg-slate-50 focus:outline-none focus:ring-2 focus:ring-buza-blue">
                    Generar códigos de recuperación nuevos
                </button>
            </form>

            @if ($canDisable)
                <form method="POST" action="{{ route('two-factor.disable') }}" class="mt-4">
                    @csrf
                    @method('DELETE')
                    <button type="submit"
                        class="w-full rounded-lg border border-red-300 bg-white px-4 py-3 text-base font-semibold text-red-700 hover:bg-red-50 focus:outline-none focus:ring-2 focus:ring-red-500">
                        Desactivar verificación en dos pasos
                    </button>
                </form>
            @endif
        @endif

        <div class="mt-6 text-center">
            @if ($user->isAdmin() && $state !== 'active')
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
