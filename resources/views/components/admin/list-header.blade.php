{{-- Title of an admin list with its "new" button. --}}
@props(['title', 'createRoute' => null, 'createLabel' => null])

<div class="flex flex-wrap items-center justify-between gap-4">
    <h1 class="text-2xl font-semibold text-slate-900">{{ $title }}</h1>
    @if ($createRoute)
        <a href="{{ route($createRoute) }}"
            class="inline-flex min-h-11 items-center rounded-lg bg-buza-blue px-5 text-base font-semibold text-white hover:bg-buza-blue/90">
            {{ $createLabel }}
        </a>
    @endif
</div>
