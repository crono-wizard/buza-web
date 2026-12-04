@extends('layouts.app')

@section('title', 'Bitácora · BUZA Gestión')

@section('page')
    <h1 class="text-2xl font-semibold text-slate-900">Bitácora</h1>

    @include('gestion.admin.activity._tabs')

    @include('gestion.admin._filters', ['action' => route('admin.activity.index'), 'extra' => 'gestion.admin.activity._activity-filters'])

    <p class="mt-4 text-sm text-slate-600">{{ $logs->total() }} {{ $logs->total() === 1 ? 'registro' : 'registros' }}. Se conservan 12 meses.</p>

    <ul class="mt-3 space-y-3">
        @forelse ($logs as $log)
            @php($details = $log->details())
            <li class="rounded-xl bg-white p-4 shadow-sm ring-1 ring-slate-200">
                <div class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1">
                    <p class="font-semibold text-slate-900">{{ $log->actionLabel() }}</p>
                    <p class="text-sm text-slate-600"><time datetime="{{ $log->created_at->toIso8601String() }}">{{ $log->created_at->format('d/m/Y H:i:s') }}</time></p>
                </div>
                <p class="mt-1 break-words text-base text-slate-800">{{ $log->subjectDescription() }}</p>
                <dl class="mt-2 grid grid-cols-1 gap-x-4 gap-y-1 text-sm text-slate-600 sm:grid-cols-3">
                    <div><dt class="inline">Usuario:</dt> <dd class="inline text-slate-800">{{ $log->user?->name ?? 'Sistema (consola)' }}</dd></div>
                    <div><dt class="inline">Sucursal:</dt> <dd class="inline text-slate-800">{{ $log->branch?->name ?? '—' }}</dd></div>
                    <div><dt class="inline">IP:</dt> <dd class="inline break-all text-slate-800">{{ $log->ip ?? '—' }}</dd></div>
                </dl>

                @if ($details['fields'] !== [] || $details['changes'] !== [])
                    <details class="mt-3 rounded-lg bg-slate-50 p-3">
                        <summary class="min-h-11 cursor-pointer py-2 text-base font-medium text-buza-blue">Ver detalle</summary>
                        @if ($details['fields'] !== [])
                            <dl class="mt-2 space-y-1 text-sm">
                                @foreach ($details['fields'] as $key => $value)
                                    <div class="break-words"><dt class="inline font-medium text-slate-700">{{ \App\Models\ActivityLog::fieldLabel($key) }}:</dt> <dd class="inline text-slate-900">{{ \App\Models\ActivityLog::displayValue($value) }}</dd></div>
                                @endforeach
                            </dl>
                        @endif
                        @if ($details['changes'] !== [])
                            <ul class="mt-2 space-y-2 text-sm">
                                @foreach ($details['changes'] as $key => [$before, $after])
                                    <li class="break-words">
                                        <p class="font-medium text-slate-700">{{ \App\Models\ActivityLog::fieldLabel($key) }}</p>
                                        <p><span class="text-slate-500">Antes:</span> <span class="text-slate-900">{{ \App\Models\ActivityLog::displayValue($before) }}</span></p>
                                        <p><span class="text-slate-500">Después:</span> <span class="text-slate-900">{{ \App\Models\ActivityLog::displayValue($after) }}</span></p>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </details>
                @endif
            </li>
        @empty
            <li class="rounded-xl bg-white p-4 text-slate-600 shadow-sm ring-1 ring-slate-200">No hay registros con estos filtros.</li>
        @endforelse
    </ul>

    <div class="mt-6">{{ $logs->links() }}</div>
@endsection
