{{-- Printable ticket page (HtmlTicketRenderer, TIC-06): no JavaScript, only ticket.css. --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $title }} · BUZA</title>
    @vite('resources/css/ticket.css')
</head>
<body>
    @yield('content')
</body>
</html>
