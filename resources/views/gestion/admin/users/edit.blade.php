@extends('layouts.app')

@section('title', 'Editar usuario · BUZA Gestión')

@section('page')
    <h1 class="text-2xl font-semibold text-slate-900">
        {{ $user->name }}
        @unless ($user->is_active)
            <span class="ml-2 rounded-full bg-slate-200 px-3 py-1 text-sm font-semibold text-slate-700">Inactivo</span>
        @endunless
    </h1>
    <p class="mt-1 text-base text-slate-600">
        {{ $user->username }} · {{ $user->role->label() }} · 2FA {{ $user->hasConfirmedTwoFactor() ? 'activa' : 'no' }}
        · Último acceso: {{ $user->last_login_at?->format('d/m/Y H:i') ?? 'nunca' }}
    </p>

    @if (session('temporary_password'))
        <div class="mt-6 rounded-xl bg-amber-50 p-5 text-amber-900 ring-1 ring-amber-200" role="status">
            <p class="text-base font-semibold">Contraseña temporal (se muestra una sola vez)</p>
            <p class="mt-2 font-mono text-2xl tracking-wider text-slate-900 select-all">{{ session('temporary_password') }}</p>
            <p class="mt-2 text-sm">Entrégasela al usuario. Al entrar deberá cambiarla.</p>
        </div>
    @endif

    @error('user')
        <p class="mt-6 rounded-lg bg-red-50 px-4 py-3 text-base text-red-800" role="alert">{{ $message }}</p>
    @enderror

    <form method="POST" action="{{ route('admin.users.update', $user) }}" class="mt-6">
        @csrf
        @method('PUT')
        @include('gestion.admin.users._form')
    </form>

    <section class="mt-6 space-y-3 rounded-2xl bg-white p-6 shadow-sm ring-1 ring-slate-200" aria-labelledby="acciones">
        <h2 id="acciones" class="text-lg font-semibold text-slate-900">Acciones</h2>

        @can('resetPassword', $user)
            <form method="POST" action="{{ route('admin.users.reset-password', $user) }}" x-data="confirmSubmit"
                x-on:submit="confirm" data-confirm="¿Asignar una contraseña temporal a {{ $user->username }} y cerrar sus sesiones?">
                @csrf
                <button type="submit" class="inline-flex min-h-11 w-full items-center justify-center rounded-lg border border-slate-300 px-5 text-base font-semibold text-slate-700 hover:bg-slate-50 sm:w-auto">
                    Restablecer contraseña
                </button>
            </form>
        @endcan

        @can('resetTwoFactor', $user)
            <form method="POST" action="{{ route('admin.users.reset-two-factor', $user) }}" x-data="confirmSubmit"
                x-on:submit="confirm" data-confirm="¿Quitar la verificación en dos pasos de {{ $user->username }} y cerrar sus sesiones?">
                @csrf
                <button type="submit" class="inline-flex min-h-11 w-full items-center justify-center rounded-lg border border-slate-300 px-5 text-base font-semibold text-slate-700 hover:bg-slate-50 sm:w-auto">
                    Quitar verificación en dos pasos
                </button>
            </form>
        @endcan

        @can('toggleActive', $user)
            <form method="POST" action="{{ route('admin.users.status', $user) }}" x-data="confirmSubmit" x-on:submit="confirm"
                data-confirm="{{ $user->is_active ? "¿Desactivar a {$user->username}? Se cerrarán sus sesiones." : "¿Reactivar a {$user->username}?" }}">
                @csrf
                @method('PATCH')
                <button type="submit" @class([
                    'inline-flex min-h-11 w-full items-center justify-center rounded-lg border px-5 text-base font-semibold sm:w-auto',
                    'border-red-300 text-red-700 hover:bg-red-50' => $user->is_active,
                    'border-slate-300 text-slate-700 hover:bg-slate-50' => ! $user->is_active,
                ])>
                    {{ $user->is_active ? 'Desactivar' : 'Reactivar' }}
                </button>
            </form>
        @else
            <p class="text-sm text-slate-600">Tu propia contraseña y tu verificación en dos pasos se cambian desde tu menú de cuenta.</p>
        @endcan
    </section>
@endsection
