@extends('layouts.app')

@section('title', 'Caja · BUZA Gestión')
@section('wide', true)

@section('page')
    @php($session = $report->session)
    @php($canMove = auth()->user()->isAdmin() || auth()->user()->can_record_cash_movements)

    <div class="flex flex-wrap items-center justify-between gap-4">
        <h1 class="text-2xl font-semibold text-slate-900">Caja en curso</h1>
        <a href="{{ route('pos.cash.print', $session) }}"
            class="inline-flex min-h-11 items-center rounded-lg border border-slate-300 bg-white px-5 text-base font-medium text-slate-700 hover:bg-slate-50">
            Imprimir
        </a>
    </div>

    @if ($session->isStale())
        <p class="mt-4 rounded-lg bg-amber-50 px-4 py-3 text-base text-amber-900" role="alert">
            Esta caja es del {{ $session->business_date->format('d/m/Y') }}. Ciérrala para volver a vender.
        </p>
    @endif

    <div class="mt-6 grid gap-6 lg:grid-cols-2">
        @if ($canMove && ! $session->isStale())
            {{-- CAJ-10 / HU-12 --}}
            <section class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200">
                <h2 class="text-lg font-semibold text-slate-900">Retiro o gasto</h2>
                <form method="POST" action="{{ route('pos.cash.movements.store') }}" class="mt-4 space-y-4">
                    @csrf
                    <fieldset>
                        <legend class="text-base font-medium text-slate-700">Tipo</legend>
                        <div class="mt-2 flex gap-3">
                            @foreach (\App\Enums\CashMovementType::cases() as $type)
                                <label class="flex min-h-11 items-center gap-2 rounded-lg border border-slate-300 px-4">
                                    <input type="radio" name="type" value="{{ $type->value }}" @checked(old('type', 'withdrawal') === $type->value) class="size-5">
                                    {{ $type->label() }}
                                </label>
                            @endforeach
                        </div>
                    </fieldset>
                    <x-form.input name="amount" label="Monto" inputmode="decimal" autocomplete="off" required />
                    <x-form.input name="reason" label="Motivo" maxlength="255" required />
                    <x-form.button>Registrar</x-form.button>
                </form>
            </section>
        @endif

        {{-- CAJ-05 / HU-13 --}}
        <section class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200">
            <h2 class="text-lg font-semibold text-slate-900">Cerrar caja</h2>
            <p class="mt-1 text-sm text-slate-600">
                Efectivo esperado: <strong>@money($report->totals->money('expected_cash'))</strong>. El arqueo es opcional.
            </p>
            <form method="POST" action="{{ route('pos.cash.close') }}" class="mt-4 space-y-4"
                x-data="confirmSubmit" x-on:submit="confirm" data-confirm="¿Cerrar la caja? Después no se podrán registrar ventas ni movimientos en ella.">
                @csrf
                <x-form.input name="counted_cash" label="Efectivo contado (opcional)" inputmode="decimal" autocomplete="off" />
                <x-form.button>Cerrar caja</x-form.button>
            </form>
        </section>
    </div>

    <div class="mt-6">
        @include('pos.cash._report', ['report' => $report, 'saleRoute' => 'pos.sales.show'])
    </div>
@endsection
