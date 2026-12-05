{{-- Toppings or categories: $title, $rows (name, included, extra, standalone, total, extras_total, standalone_total). P-47: "Sueltos" = standalone pieces. --}}
<section class="mt-6 rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-200 sm:p-5">
    <h2 class="text-lg font-semibold text-slate-900">{{ $title }}</h2>
    <div class="mt-3 overflow-x-auto">
        <table class="w-full text-left text-sm sm:text-base">
            <thead class="text-sm text-slate-600">
                <tr>
                    <th class="py-2 pr-2">Nombre</th><th class="py-2 text-right">Incluido</th><th class="py-2 pl-2 text-right">Extra</th>
                    <th class="py-2 pl-2 text-right">Sueltos</th><th class="py-2 pl-2 text-right">Importe extras</th><th class="py-2 pl-2 text-right">Importe sueltos</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($rows as $row)
                    <tr>
                        <td class="py-2 pr-2 break-words">{{ $row['name'] }}</td>
                        <td class="py-2 text-right tabular-nums">{{ $row['included'] }}</td>
                        <td class="py-2 pl-2 text-right tabular-nums">{{ $row['extra'] }}</td>
                        <td class="py-2 pl-2 text-right tabular-nums">{{ $row['standalone'] }}</td>
                        <td class="py-2 pl-2 text-right font-semibold whitespace-nowrap tabular-nums">@money($row['extras_total'])</td>
                        <td class="py-2 pl-2 text-right font-semibold whitespace-nowrap tabular-nums">@money($row['standalone_total'])</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="py-2 text-slate-600">Sin toppings en el periodo.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>
