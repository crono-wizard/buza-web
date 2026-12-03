@extends('layouts.gestion')

@section('title', 'Verificación en dos pasos · BUZA Gestión')

@php($recovery = $errors->has('recovery_code'))

@section('content')
    <x-auth-card title="Verificación en dos pasos">
        <div x-data="twoFactorChallenge" data-recovery="{{ $recovery ? 'true' : 'false' }}">
            <form method="POST" action="{{ route('two-factor.login.store') }}" class="space-y-5">
                @csrf

                <div x-show="usingCode" @if ($recovery) x-cloak @endif>
                    <p class="mb-5 text-base text-slate-600">
                        Escribe el código de 6 dígitos de tu aplicación de autenticación.
                    </p>
                    <x-form.input name="code" label="Código" inputmode="numeric" pattern="[0-9]*"
                        maxlength="6" autocomplete="one-time-code" x-ref="code"
                        x-bind:disabled="usingRecovery" :autofocus="! $recovery" />
                </div>

                <div x-show="usingRecovery" @if (! $recovery) x-cloak @endif>
                    <p class="mb-5 text-base text-slate-600">
                        Escribe uno de tus códigos de recuperación. Cada código sirve una sola vez.
                    </p>
                    <x-form.input name="recovery_code" label="Código de recuperación" autocomplete="off"
                        autocapitalize="none" autocorrect="off" spellcheck="false" x-ref="recoveryCode"
                        x-bind:disabled="usingCode" :autofocus="$recovery" />
                </div>

                {{-- P-29: skips the challenge on this browser for 30 days; the password is always asked. --}}
                <div>
                    <label class="flex items-start gap-3 text-base text-slate-700">
                        <input type="checkbox" name="remember_device" value="1"
                            class="mt-1 size-5 rounded border-slate-300 text-buza-blue focus:ring-buza-blue">
                        <span>Confiar en este dispositivo 30 días</span>
                    </label>
                    <p class="mt-1 pl-8 text-sm text-slate-500">No la marques en equipos compartidos.</p>
                </div>

                <x-form.button>Verificar</x-form.button>
            </form>

            <div class="mt-6 text-center">
                <button type="button" x-show="usingCode" x-on:click="useRecoveryCode" @if ($recovery) x-cloak @endif
                    class="px-4 py-3 text-base font-medium text-slate-600 underline hover:text-slate-900">
                    Usar un código de recuperación
                </button>
                <button type="button" x-show="usingRecovery" x-on:click="useCode" @if (! $recovery) x-cloak @endif
                    class="px-4 py-3 text-base font-medium text-slate-600 underline hover:text-slate-900">
                    Usar el código de la aplicación
                </button>
            </div>
        </div>
    </x-auth-card>
@endsection
