@extends('layouts.app')

@section('title', 'Nuevo usuario · BUZA Gestión')

@section('page')
    <h1 class="text-2xl font-semibold text-slate-900">Nuevo usuario</h1>
    <p class="mt-2 text-base text-slate-600">
        Se le asignará una contraseña temporal que verás una sola vez y que deberá cambiar al entrar.
    </p>

    <form method="POST" action="{{ route('admin.users.store') }}" class="mt-6">
        @csrf
        @include('gestion.admin.users._form')
    </form>
@endsection
