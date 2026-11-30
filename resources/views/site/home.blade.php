@extends('layouts.site')

@section('title', 'BUZA | Frozen yogurt griego')
@section('description', 'BUZA Greek Frozen Yogurt. Próximamente nuestro sitio. Visítanos en nuestras sucursales Pádel y Reforma.')
@section('body-class', 'bg-buza-blue text-white')

@section('content')
    <main class="mx-auto flex min-h-screen max-w-2xl flex-col items-center justify-center px-6 py-16 text-center">
        <picture>
            <source srcset="{{ asset('images/logo.webp') }}" type="image/webp">
            <img src="{{ asset('images/logo.jpg') }}"
                 alt="BUZA Greek Frozen Yogurt"
                 width="512" height="512"
                 class="size-56 rounded-full sm:size-72">
        </picture>

        <p class="mt-8 text-lg tracking-[0.3em] text-white/80 uppercase">Frozen yogurt griego</p>

        <h1 class="mt-10 text-4xl font-light tracking-wide sm:text-5xl">Próximamente</h1>
        <p class="mt-4 text-white/80">Estamos preparando nuestro sitio.</p>

        <section class="mt-14 w-full" aria-labelledby="sucursales">
            <h2 id="sucursales" class="text-sm tracking-[0.25em] text-white/70 uppercase">Sucursales</h2>
            <ul class="mt-4 flex flex-col items-center justify-center gap-3 sm:flex-row sm:gap-6">
                <li class="w-40 rounded-full border border-white/40 px-6 py-2 text-lg">Pádel</li>
                <li class="w-40 rounded-full border border-white/40 px-6 py-2 text-lg">Reforma</li>
            </ul>
        </section>
    </main>
@endsection
