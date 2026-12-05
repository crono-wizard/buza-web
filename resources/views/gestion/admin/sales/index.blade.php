@extends('layouts.app')

@section('title', 'Ventas · BUZA Gestión')

@section('page')
    <h1 class="text-2xl font-semibold text-slate-900">Ventas</h1>

    @include('gestion.admin._filters', ['action' => route('admin.sales.index'), 'includeLegacy' => $includeLegacy])

    <div class="mt-6 overflow-x-auto rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200">
        <table class="w-full text-left text-base">
            <thead class="text-sm text-slate-600">
                <tr><th class="py-2">Folio</th><th class="py-2">Fecha</th><th class="py-2">Sucursal</th><th class="py-2">Atendió</th><th class="py-2">Pago</th><th class="py-2 text-right">Total</th></tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($sales as $sale)
                    <tr>
                        <td class="py-2">
                            <a href="{{ route('admin.sales.show', $sale) }}" class="font-semibold text-buza-blue underline">{{ $sale->folio }}</a>
                            @if ($sale->isVoided())
                                <span class="ml-1 rounded-full bg-red-100 px-2 py-0.5 text-xs font-semibold text-red-800">Anulada</span>
                            @endif
                            @if ($sale->isLegacy())
                                <span class="ml-1 rounded-full bg-slate-200 px-2 py-0.5 text-xs font-semibold text-slate-700">Legacy</span>
                            @endif
                        </td>
                        <td class="py-2">{{ $sale->sold_at->format('d/m/Y H:i') }}</td>
                        <td class="py-2">{{ $sale->branch->name }}</td>
                        <td class="py-2">{{ $sale->user->name }}</td>
                        <td class="py-2">{{ $sale->payment_method->label() }}</td>
                        <td @class(['py-2 text-right', 'text-slate-500 line-through' => $sale->isVoided()])>@money($sale->total)</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="py-4 text-slate-600">No hay ventas en el periodo.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-6">{{ $sales->links() }}</div>
@endsection
