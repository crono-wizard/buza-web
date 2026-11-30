<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'BUZA Greek Frozen Yogurt')</title>
    @hasSection('description')
        <meta name="description" content="@yield('description')">
    @endif
    <meta name="theme-color" content="#2b5480">
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="32x32">
    <link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="@yield('body-class', 'bg-white text-slate-800') min-h-screen font-sans antialiased">
    @yield('content')
</body>
</html>
