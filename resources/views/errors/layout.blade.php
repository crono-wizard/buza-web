{{--
    Shared error page (docs/arquitectura.md §10.1). Each code view extends it with
    heading, description and, optionally, loginAction. $errorLayout and
    $isManagement come from the view composer in AppServiceProvider: the
    management layout only on the management domain, the site layout elsewhere.
    Never shows technical details of the error.
--}}
@extends($errorLayout)

@section('title', $heading.($isManagement ? ' · BUZA Gestión' : ' · BUZA'))

@unless ($isManagement)
    @section('body-class', 'bg-buza-blue text-white')
@endunless

@section('content')
    @if ($isManagement)
        <x-auth-card :title="$heading">
            <p class="text-base text-slate-600">{{ $description }}</p>

            @if ($loginAction ?? false)
                <a href="{{ route('login') }}"
                    class="mt-6 block w-full rounded-lg bg-buza-blue px-4 py-3 text-center text-lg font-semibold text-white hover:bg-buza-blue/90 focus:outline-none focus:ring-2 focus:ring-buza-blue focus:ring-offset-2">
                    Volver a iniciar sesión
                </a>
            @else
                <a href="{{ route('gestion.home') }}"
                    class="mt-6 block w-full rounded-lg border border-slate-300 bg-white px-4 py-3 text-center text-base font-semibold text-slate-700 hover:bg-slate-50 focus:outline-none focus:ring-2 focus:ring-buza-blue">
                    Volver al inicio
                </a>
            @endif
        </x-auth-card>
    @else
        <main class="mx-auto flex min-h-screen max-w-2xl flex-col items-center justify-center px-6 py-16 text-center">
            <picture>
                <source srcset="{{ asset('images/logo.webp') }}" type="image/webp">
                <img src="{{ asset('images/logo.jpg') }}" alt="BUZA Greek Frozen Yogurt"
                    width="512" height="512" class="size-36 rounded-full sm:size-44">
            </picture>

            <h1 class="mt-10 text-3xl font-light tracking-wide sm:text-4xl">{{ $heading }}</h1>
            <p class="mt-4 text-lg text-white/80">{{ $description }}</p>

            <a href="{{ route('site.home') }}"
                class="mt-10 inline-block rounded-full border border-white/60 px-8 py-3 text-lg hover:bg-white/10 focus:outline-none focus:ring-2 focus:ring-white">
                Volver al inicio
            </a>
        </main>
    @endif
@endsection
