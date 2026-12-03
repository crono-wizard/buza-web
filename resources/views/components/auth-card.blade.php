@props(['title'])

{{-- Centered card for authentication screens; large touch targets for tablets. --}}
<main class="flex min-h-screen items-center justify-center px-4 py-10">
    <div class="w-full max-w-md">
        <p class="mb-6 text-center text-2xl font-bold tracking-wide text-buza-blue">BUZA Gestión</p>

        <section class="rounded-2xl bg-white p-6 shadow-sm ring-1 ring-slate-200 sm:p-8">
            <h1 class="text-xl font-semibold text-slate-900">{{ $title }}</h1>

            @if (session('status'))
                <p class="mt-4 rounded-lg bg-sky-50 px-4 py-3 text-sm text-sky-900" role="status">
                    {{ __(session('status')) }}
                </p>
            @endif

            <div class="mt-6">
                {{ $slot }}
            </div>
        </section>
    </div>
</main>
