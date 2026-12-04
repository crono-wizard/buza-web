@extends('layouts.app')

@section('title', 'Caja · BUZA Gestión')

@section('page')
    <section class="mx-auto max-w-xl rounded-2xl bg-white p-6 shadow-sm ring-1 ring-slate-200">
        @if ($stale)
            {{-- CAJ-09 --}}
            <h1 class="text-xl font-semibold text-slate-900">Hay una caja abierta del {{ $stale->business_date->format('d/m/Y') }}</h1>
            <p class="mt-2 text-base text-slate-600">No se puede vender hasta cerrarla. Revisa el corte y ciérrala.</p>
            <a href="{{ route('pos.cash.current') }}"
                class="mt-6 inline-flex min-h-11 items-center rounded-lg bg-buza-blue px-5 text-base font-semibold text-white hover:bg-buza-blue/90">
                Ir al corte para cerrarla
            </a>
        @elseif ($todayClosed)
            <h1 class="text-xl font-semibold text-slate-900">La caja de hoy ya se cerró</h1>
            <p class="mt-2 text-base text-slate-600">
                Solo un admin puede reabrirla, desde Administración › Cajas.
            </p>
            <a href="{{ route('pos.cash.show', $todayClosed) }}"
                class="mt-6 inline-flex min-h-11 items-center rounded-lg border border-slate-300 px-5 text-base font-medium text-slate-700 hover:bg-slate-50">
                Ver el corte de hoy
            </a>
        @else
            {{-- CAJ-01 / HU-11 --}}
            <h1 class="text-xl font-semibold text-slate-900">Abrir caja · {{ $branch->name }}</h1>
            <p class="mt-2 text-base text-slate-600">Cuenta el efectivo con el que empiezas el turno. Puede ser 0.</p>

            <form method="POST" action="{{ route('pos.cash.open') }}" class="mt-6 space-y-6">
                @csrf
                <x-form.input name="opening_float" label="Fondo inicial" inputmode="decimal" autocomplete="off" required autofocus />
                <x-form.button>Abrir caja</x-form.button>
            </form>
        @endif
    </section>
@endsection
