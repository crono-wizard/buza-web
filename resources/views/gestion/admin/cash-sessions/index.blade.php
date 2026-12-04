@extends('layouts.app')

@section('title', 'Cajas · BUZA Gestión')

@section('page')
    <h1 class="text-2xl font-semibold text-slate-900">Cajas</h1>

    @include('gestion.admin._filters', ['action' => route('admin.cash-sessions.index')])

    <div class="mt-6 overflow-x-auto rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200">
        <table class="w-full text-left text-base">
            <thead class="text-sm text-slate-600">
                <tr>
                    <th class="py-2">Día</th><th class="py-2">Sucursal</th><th class="py-2">Estado</th>
                    <th class="py-2 text-right">Ventas</th><th class="py-2 text-right">Neto</th><th class="py-2 text-right">Diferencia</th><th class="py-2"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($sessions as $session)
                    <tr>
                        <td class="py-2">{{ $session->business_date->format('d/m/Y') }}</td>
                        <td class="py-2">{{ $session->branch->name }}</td>
                        <td class="py-2">
                            {{ $session->isOpen() ? 'Abierta' : 'Cerrada' }}
                            @if ($session->last_adjusted_at)
                                <span class="ml-1 rounded-full bg-amber-100 px-2 py-0.5 text-xs font-semibold text-amber-900">Ajustado</span>
                            @endif
                        </td>
                        <td class="py-2 text-right">{{ $session->sales_count ?? '—' }}</td>
                        <td class="py-2 text-right">{{ $session->net_total === null ? '—' : \App\Services\Pricing\Money::display($session->net_total) }}</td>
                        <td class="py-2 text-right">{{ $session->cash_difference === null ? '—' : \App\Services\Pricing\Money::display($session->cash_difference) }}</td>
                        <td class="py-2 text-right">
                            <a href="{{ route('admin.cash-sessions.show', $session) }}" class="font-semibold text-buza-blue underline">Ver corte</a>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="py-4 text-slate-600">No hay cajas en el periodo.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-6">{{ $sessions->links() }}</div>
@endsection
