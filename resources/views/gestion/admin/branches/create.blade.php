@extends('layouts.app')

@section('title', 'Nueva sucursal · BUZA Gestión')

@section('page')
    <h1 class="text-2xl font-semibold text-slate-900">Nueva sucursal</h1>

    <form method="POST" action="{{ route('admin.branches.store') }}" class="mt-6">
        @csrf
        @include('gestion.admin.branches._form')
    </form>
@endsection
