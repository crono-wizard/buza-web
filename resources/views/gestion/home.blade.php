@extends('layouts.gestion')

@section('title', 'Inicio · BUZA Gestión')

@section('content')
    {{-- Provisional home (auth module). Branch selection arrives with AUT-04. --}}
    <main class="mx-auto max-w-3xl px-4 py-10 sm:px-6">
        <header class="flex flex-wrap items-center justify-between gap-4">
            <p class="text-2xl font-bold tracking-wide text-buza-blue">BUZA Gestión</p>

            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit"
                    class="rounded-lg border border-slate-300 bg-white px-5 py-3 text-base font-semibold text-slate-700 hover:bg-slate-50 focus:outline-none focus:ring-2 focus:ring-buza-blue">
                    Cerrar sesión
                </button>
            </form>
        </header>

        @if (session('status'))
            <p class="mt-6 rounded-lg bg-sky-50 px-4 py-3 text-sm text-sky-900" role="status">
                {{ session('status') }}
            </p>
        @endif

        <section class="mt-8 rounded-2xl bg-white p-6 shadow-sm ring-1 ring-slate-200">
            <h1 class="text-xl font-semibold text-slate-900">{{ auth()->user()->name }}</h1>
            <p class="mt-1 text-slate-600">{{ auth()->user()->role->label() }}</p>

            <div class="mt-6 flex flex-wrap gap-3">
                <a href="{{ route('password.change') }}"
                    class="inline-block rounded-lg border border-slate-300 px-5 py-3 text-base font-medium text-slate-700 hover:bg-slate-50 focus:outline-none focus:ring-2 focus:ring-buza-blue">
                    Cambiar contraseña
                </a>
                <a href="{{ route('two-factor.setup') }}"
                    class="inline-block rounded-lg border border-slate-300 px-5 py-3 text-base font-medium text-slate-700 hover:bg-slate-50 focus:outline-none focus:ring-2 focus:ring-buza-blue">
                    Verificación en dos pasos
                </a>
            </div>
        </section>
    </main>
@endsection
