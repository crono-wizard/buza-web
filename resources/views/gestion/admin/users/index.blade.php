@extends('layouts.app')

@section('title', 'Usuarios · BUZA Gestión')

@section('page')
    <div class="flex flex-wrap items-center justify-between gap-4">
        <h1 class="text-2xl font-semibold text-slate-900">Usuarios</h1>
        <a href="{{ route('admin.users.create') }}"
            class="inline-flex min-h-11 items-center rounded-lg bg-buza-blue px-5 text-base font-semibold text-white hover:bg-buza-blue/90">
            Nuevo usuario
        </a>
    </div>

    <ul class="mt-6 space-y-3">
        @foreach ($users as $user)
            <li class="flex flex-wrap items-center justify-between gap-4 rounded-xl bg-white p-5 shadow-sm ring-1 ring-slate-200">
                <div>
                    <p class="text-lg font-semibold text-slate-900">
                        {{ $user->name }}
                        <span class="ml-2 text-sm font-medium text-slate-500">{{ $user->username }}</span>
                        @unless ($user->is_active)
                            <span class="ml-2 rounded-full bg-slate-200 px-2 py-0.5 text-xs font-semibold text-slate-700">Inactivo</span>
                        @endunless
                    </p>
                    <p class="mt-1 text-sm text-slate-600">
                        {{ $user->role->label() }}
                        @unless ($user->isAdmin())
                            · {{ $user->branches->pluck('name')->join(', ') ?: 'Sin sucursal' }}
                            @if ($user->can_record_cash_movements) · Movimientos de efectivo @endif
                        @endunless
                        · 2FA {{ $user->hasConfirmedTwoFactor() ? 'activa' : 'no' }}
                        · Último acceso: {{ $user->last_login_at?->format('d/m/Y H:i') ?? 'nunca' }}
                    </p>
                </div>
                <a href="{{ route('admin.users.edit', $user) }}"
                    class="inline-flex min-h-11 items-center rounded-lg border border-slate-300 px-5 text-base font-medium text-slate-700 hover:bg-slate-50">
                    Editar
                </a>
            </li>
        @endforeach
    </ul>
@endsection
