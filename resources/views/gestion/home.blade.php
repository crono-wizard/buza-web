@extends('layouts.app')

@section('title', 'Inicio · BUZA Gestión')

@section('page')
    @php($branch = app(\App\Services\Branches\BranchContext::class)->branch())

    <section class="rounded-2xl bg-white p-6 shadow-sm ring-1 ring-slate-200">
        <h1 class="text-xl font-semibold text-slate-900">Hola, {{ auth()->user()->name }}</h1>

        @if ($branch)
            <p class="mt-2 text-base text-slate-600">
                Estás trabajando en la sucursal <strong class="text-slate-900">{{ $branch->name }}</strong>.
                El punto de venta llega en el siguiente módulo.
            </p>
        @else
            <p class="mt-2 text-base text-slate-600">Modo Administración.</p>

            <div class="mt-6 grid gap-4 sm:grid-cols-2">
                <a href="{{ route('admin.branches.index') }}"
                    class="rounded-xl border border-slate-200 p-5 hover:border-buza-blue hover:bg-slate-50">
                    <span class="block text-lg font-semibold text-slate-900">Sucursales</span>
                    <span class="mt-1 block text-sm text-slate-600">Datos, folios y ticket de cada sucursal.</span>
                </a>
                <a href="{{ route('admin.users.index') }}"
                    class="rounded-xl border border-slate-200 p-5 hover:border-buza-blue hover:bg-slate-50">
                    <span class="block text-lg font-semibold text-slate-900">Usuarios</span>
                    <span class="mt-1 block text-sm text-slate-600">Altas, sucursales, permisos y accesos.</span>
                </a>
                <a href="{{ route('admin.prices.edit') }}"
                    class="rounded-xl border border-slate-200 p-5 hover:border-buza-blue hover:bg-slate-50">
                    <span class="block text-lg font-semibold text-slate-900">Precios</span>
                    <span class="mt-1 block text-sm text-slate-600">Precio base, extras y precios propios de cada sucursal.</span>
                </a>
                <a href="{{ route('admin.toppings.index') }}"
                    class="rounded-xl border border-slate-200 p-5 hover:border-buza-blue hover:bg-slate-50">
                    <span class="block text-lg font-semibold text-slate-900">Catálogo</span>
                    <span class="mt-1 block text-sm text-slate-600">Productos, tamaños y toppings.</span>
                </a>
            </div>
        @endif
    </section>
@endsection
