@extends('layouts.app')

@section('title', 'Sucursales · BUZA Gestión')

@section('page')
    <div class="flex flex-wrap items-center justify-between gap-4">
        <h1 class="text-2xl font-semibold text-slate-900">Sucursales</h1>
        <a href="{{ route('admin.branches.create') }}"
            class="inline-flex min-h-11 items-center rounded-lg bg-buza-blue px-5 text-base font-semibold text-white hover:bg-buza-blue/90">
            Nueva sucursal
        </a>
    </div>

    <ul class="mt-6 space-y-3">
        @forelse ($branches as $branch)
            <li class="flex flex-wrap items-center justify-between gap-4 rounded-xl bg-white p-5 shadow-sm ring-1 ring-slate-200">
                <div>
                    <p class="text-lg font-semibold text-slate-900">
                        {{ $branch->name }}
                        <span class="ml-2 text-sm font-medium text-slate-500">{{ $branch->code }}</span>
                        @unless ($branch->is_active)
                            <span class="ml-2 rounded-full bg-slate-200 px-2 py-0.5 text-xs font-semibold text-slate-700">Inactiva</span>
                        @endunless
                    </p>
                    <p class="mt-1 text-sm text-slate-600">
                        Serie manual {{ $branch->manual_folio_series }} · Ticket {{ $branch->ticket_paper_width }} mm ·
                        Último folio {{ $branch->last_folio_number }} ·
                        {{ $branch->users_count }} {{ $branch->users_count === 1 ? 'usuario' : 'usuarios' }}
                    </p>
                </div>
                <a href="{{ route('admin.branches.edit', $branch) }}"
                    class="inline-flex min-h-11 items-center rounded-lg border border-slate-300 px-5 text-base font-medium text-slate-700 hover:bg-slate-50">
                    Editar
                </a>
            </li>
        @empty
            <li class="rounded-xl bg-white p-5 text-slate-600 ring-1 ring-slate-200">No hay sucursales.</li>
        @endforelse
    </ul>
@endsection
