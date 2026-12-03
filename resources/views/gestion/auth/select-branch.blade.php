@extends('layouts.app')

@section('title', 'Elegir sucursal · BUZA Gestión')

@section('page')
    <section class="mx-auto max-w-xl rounded-2xl bg-white p-6 shadow-sm ring-1 ring-slate-200">
        <h1 class="text-xl font-semibold text-slate-900">Elige la sucursal</h1>

        @if (auth()->user()->isAdmin())
            <p class="mt-2 text-base text-slate-600">Entrarás en modo Venta en la sucursal que elijas.</p>
        @endif

        @if ($branches->isEmpty())
            <p class="mt-6 text-base text-slate-600">No hay sucursales activas disponibles.</p>
        @else
            <ul class="mt-6 space-y-3">
                @foreach ($branches as $branch)
                    <li>
                        <form method="POST" action="{{ route('branch.select.store') }}">
                            @csrf
                            <input type="hidden" name="branch_id" value="{{ $branch->id }}">
                            <button type="submit"
                                class="flex w-full items-center justify-between rounded-xl border border-slate-300 px-5 py-4 text-left text-lg font-semibold text-slate-900 hover:border-buza-blue hover:bg-slate-50 focus:outline-none focus:ring-2 focus:ring-buza-blue">
                                <span>{{ $branch->name }}</span>
                                <span class="text-sm font-medium text-slate-500">{{ $branch->code }}</span>
                            </button>
                        </form>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
@endsection
