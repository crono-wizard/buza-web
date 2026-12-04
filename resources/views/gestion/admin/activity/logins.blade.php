@extends('layouts.app')

@section('title', 'Accesos · BUZA Gestión')

@section('page')
    <h1 class="text-2xl font-semibold text-slate-900">Bitácora</h1>

    @include('gestion.admin.activity._tabs')

    @include('gestion.admin._filters', ['action' => route('admin.logins.index'), 'extra' => 'gestion.admin.activity._login-filters'])

    <p class="mt-4 text-sm text-slate-600">{{ $logs->total() }} {{ $logs->total() === 1 ? 'registro' : 'registros' }}. Se conservan 12 meses.</p>

    <ul class="mt-3 space-y-3">
        @forelse ($logs as $log)
            <li class="rounded-xl bg-white p-4 shadow-sm ring-1 ring-slate-200">
                <div class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1">
                    <p @class(['font-semibold', 'text-red-800' => $log->event->isFailure(), 'text-slate-900' => ! $log->event->isFailure()])>{{ $log->event->label() }}</p>
                    <p class="text-sm text-slate-600"><time datetime="{{ $log->created_at->toIso8601String() }}">{{ $log->created_at->format('d/m/Y H:i:s') }}</time></p>
                </div>
                <dl class="mt-2 grid grid-cols-1 gap-x-4 gap-y-1 text-sm text-slate-600 sm:grid-cols-3">
                    <div><dt class="inline">Usuario:</dt> <dd class="inline break-all text-slate-800">{{ $log->user?->name ?? '—' }} ({{ $log->username ?? '—' }})</dd></div>
                    <div><dt class="inline">Sucursal:</dt> <dd class="inline text-slate-800">{{ $log->branch?->name ?? '—' }}</dd></div>
                    <div><dt class="inline">IP:</dt> <dd class="inline break-all text-slate-800">{{ $log->ip ?: '—' }}</dd></div>
                </dl>
                @if ($log->user_agent)
                    <p class="mt-1 break-all text-xs text-slate-500">{{ \Illuminate\Support\Str::limit($log->user_agent, 120) }}</p>
                @endif
            </li>
        @empty
            <li class="rounded-xl bg-white p-4 text-slate-600 shadow-sm ring-1 ring-slate-200">No hay registros con estos filtros.</li>
        @endforelse
    </ul>

    <div class="mt-6">{{ $logs->links() }}</div>
@endsection
