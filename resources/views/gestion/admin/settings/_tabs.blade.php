@php($tab = 'inline-flex min-h-11 items-center rounded-lg px-4 text-base font-medium')
<nav class="mx-auto mb-4 flex max-w-xl flex-wrap gap-2" aria-label="Ajustes">
    <a href="{{ route('admin.settings.pos.edit') }}" @class([$tab, 'bg-buza-blue text-white' => request()->routeIs('admin.settings.pos.*'), 'text-slate-700 hover:bg-slate-100' => ! request()->routeIs('admin.settings.pos.*')])>Punto de venta</a>
    <a href="{{ route('admin.settings.ticket.edit') }}" @class([$tab, 'bg-buza-blue text-white' => request()->routeIs('admin.settings.ticket.*'), 'text-slate-700 hover:bg-slate-100' => ! request()->routeIs('admin.settings.ticket.*')])>Ticket</a>
    <a href="{{ route('admin.settings.security.edit') }}" @class([$tab, 'bg-buza-blue text-white' => request()->routeIs('admin.settings.security.*'), 'text-slate-700 hover:bg-slate-100' => ! request()->routeIs('admin.settings.security.*')])>Seguridad</a>
</nav>
