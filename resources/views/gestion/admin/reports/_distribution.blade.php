{{-- Rows with name, count, percent, total (and optional category): $title, $rows. --}}
<section class="mt-6 rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-200 sm:p-5">
    <h2 class="text-lg font-semibold text-slate-900">{{ $title }}</h2>
    <ul class="mt-3 divide-y divide-slate-100">
        @forelse ($rows as $row)
            <li class="py-2">
                <div class="flex items-baseline justify-between gap-3">
                    <span class="min-w-0 break-words font-medium text-slate-900">
                        {{ $row['name'] }}
                        @isset($row['category']) <span class="text-sm font-normal text-slate-500">{{ $row['category'] }}</span> @endisset
                    </span>
                    <span class="shrink-0 text-sm text-slate-600 tabular-nums">{{ $row['count'] }} · {{ $row['percent'] }} % · <span class="font-semibold text-slate-900">@money($row['total'])</span></span>
                </div>
                <meter min="0" max="100" value="{{ $row['percent'] }}" class="mt-1 h-2 w-full" aria-label="{{ $row['percent'] }} %"></meter>
            </li>
        @empty
            <li class="py-2 text-slate-600">Sin ventas en el periodo.</li>
        @endforelse
    </ul>
</section>
