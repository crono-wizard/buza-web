{{-- Simple printable page (ticket, corte). Provisional: the tickets module replaces it (TIC-06). --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>@yield('title', 'Imprimir · BUZA Gestión')</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-white font-sans text-black antialiased">
    <div class="flex gap-3 border-b border-slate-200 p-4 print:hidden">
        <button type="button" x-data="printPage" x-on:click="print"
            class="inline-flex min-h-11 items-center rounded-lg bg-buza-blue px-5 text-base font-semibold text-white">Imprimir</button>
        <a href="{{ $back }}" class="inline-flex min-h-11 items-center rounded-lg border border-slate-300 px-5 text-base font-medium text-slate-700">Volver</a>
    </div>

    <main @class(['mx-auto p-2 text-sm leading-snug print:p-0', 'w-[80mm]' => $width === 80, 'w-[58mm]' => $width !== 80])>
        @yield('content')
    </main>
</body>
</html>
