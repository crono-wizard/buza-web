@php($tab = 'inline-flex min-h-11 items-center rounded-lg px-4 text-base font-medium')
<nav class="mt-4 flex gap-2" aria-label="Bitácora">
    <a href="{{ route('admin.activity.index') }}" @class([$tab, 'bg-buza-blue text-white' => request()->routeIs('admin.activity.*'), 'text-slate-700 hover:bg-slate-100' => ! request()->routeIs('admin.activity.*')])>Actividad</a>
    <a href="{{ route('admin.logins.index') }}" @class([$tab, 'bg-buza-blue text-white' => request()->routeIs('admin.logins.*'), 'text-slate-700 hover:bg-slate-100' => ! request()->routeIs('admin.logins.*')])>Accesos</a>
</nav>
