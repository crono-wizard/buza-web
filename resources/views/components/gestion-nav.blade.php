@php
    $link = 'inline-flex min-h-11 items-center rounded-lg px-4 text-base font-medium';
    $idle = $link.' text-slate-700 hover:bg-slate-100';
    $current = $link.' bg-buza-blue/10 text-buza-blue';
@endphp

<header class="border-b border-slate-200 bg-white">
    <div class="mx-auto flex max-w-7xl flex-wrap items-center gap-x-4 gap-y-3 px-4 py-3 sm:px-6">
        <a href="{{ route('gestion.home') }}" class="text-xl font-bold tracking-wide text-buza-blue">BUZA Gestión</a>

        <div class="flex flex-wrap items-center gap-2 text-sm">
            <span class="rounded-full bg-slate-100 px-3 py-1 font-semibold text-slate-700">Modo {{ $mode->label() }}</span>
            @if ($branch)
                <span class="rounded-full bg-buza-blue px-3 py-1 font-semibold text-white">Sucursal {{ $branch->name }}</span>
            @endif
        </div>

        <p class="ml-auto text-sm text-slate-600">{{ $user->name }} · {{ $user->role->label() }}</p>
    </div>

    <nav class="mx-auto flex max-w-7xl flex-wrap items-center gap-2 px-4 pb-3 sm:px-6" aria-label="Principal">
        <a href="{{ route('gestion.home') }}" class="{{ request()->routeIs('gestion.home') ? $current : $idle }}">{{ $branch ? 'Vender' : 'Panel' }}</a>

        @if ($branch)
            <a href="{{ route('pos.cash.current') }}" class="{{ request()->routeIs('pos.cash.current') ? $current : $idle }}">Caja</a>
            <a href="{{ route('pos.sales.index') }}" class="{{ request()->routeIs('pos.sales.*') ? $current : $idle }}">Ventas</a>
            <a href="{{ route('pos.cash.history') }}" class="{{ request()->routeIs('pos.cash.history', 'pos.cash.show') ? $current : $idle }}">Cortes</a>
        @endif

        @if ($user->isAdmin() && $mode === \App\Enums\AppMode::Admin)
            <a href="{{ route('admin.cash-sessions.index') }}" class="{{ request()->routeIs('admin.cash-sessions.*') ? $current : $idle }}">Cajas</a>
            <a href="{{ route('admin.sales.index') }}" class="{{ request()->routeIs('admin.sales.*') ? $current : $idle }}">Ventas</a>
            <a href="{{ route('admin.reports.index') }}" class="{{ request()->routeIs('admin.reports.*') ? $current : $idle }}">Reportes</a>
            <a href="{{ route('admin.branches.index') }}" class="{{ request()->routeIs('admin.branches.*') ? $current : $idle }}">Sucursales</a>
            <a href="{{ route('admin.users.index') }}" class="{{ request()->routeIs('admin.users.*') ? $current : $idle }}">Usuarios</a>
            <a href="{{ route('admin.categories.index') }}" class="{{ request()->routeIs('admin.categories.*') ? $current : $idle }}">Categorías</a>
            <a href="{{ route('admin.products.index') }}" class="{{ request()->routeIs('admin.products.*') ? $current : $idle }}">Productos</a>
            <a href="{{ route('admin.sizes.index') }}" class="{{ request()->routeIs('admin.sizes.*') ? $current : $idle }}">Tamaños</a>
            <a href="{{ route('admin.toppings.index') }}" class="{{ request()->routeIs('admin.toppings.*') ? $current : $idle }}">Toppings</a>
            <a href="{{ route('admin.prices.edit') }}" class="{{ request()->routeIs('admin.prices.*', 'admin.branch-prices.*') ? $current : $idle }}">Precios</a>
            <a href="{{ route('admin.settings.pos.edit') }}" class="{{ request()->routeIs('admin.settings.*') ? $current : $idle }}">Ajustes</a>
            <a href="{{ route('admin.activity.index') }}" class="{{ request()->routeIs('admin.activity.*', 'admin.logins.*') ? $current : $idle }}">Bitácora</a>
            <a href="{{ route('branch.select') }}" class="{{ $idle }} border border-slate-300">Modo Venta</a>
        @elseif ($user->isAdmin())
            <form method="POST" action="{{ route('mode.admin') }}">
                @csrf
                <button type="submit" class="{{ $idle }} border border-slate-300">Modo Administración</button>
            </form>
        @elseif ($canChangeBranch)
            <a href="{{ route('branch.select') }}" class="{{ request()->routeIs('branch.select') ? $current : $idle }}">Cambiar sucursal</a>
        @endif

        <div class="ml-auto flex flex-wrap items-center gap-2">
            <a href="{{ route('printing.settings') }}" class="{{ request()->routeIs('printing.*') ? $current : $idle }}">Impresión</a>
            <a href="{{ route('password.change') }}" class="{{ request()->routeIs('password.change') ? $current : $idle }}">Cambiar contraseña</a>
            <a href="{{ route('two-factor.setup') }}" class="{{ $idle }}">Verificación en dos pasos</a>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="{{ $idle }}">Cerrar sesión</button>
            </form>
        </div>
    </nav>
</header>
