{{-- Authenticated management pages: navigation, notices and the page content. --}}
@extends('layouts.gestion')

@section('content')
    <x-gestion-nav />

    <main @class(["mx-auto px-4 py-6 sm:px-6", "max-w-7xl" => View::hasSection("wide"), "max-w-5xl" => ! View::hasSection("wide")])>
        @if (session('status'))
            <p class="mb-6 rounded-lg bg-sky-50 px-4 py-3 text-base text-sky-900" role="status">
                {{ __(session('status')) }}
            </p>
        @endif

        @yield('page')
    </main>
@endsection
