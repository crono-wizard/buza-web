@extends('layouts.app')

@section('title', 'Editar sucursal · BUZA Gestión')

@section('page')
    <h1 class="text-2xl font-semibold text-slate-900">Editar {{ $branch->name }}</h1>

    <form method="POST" action="{{ route('admin.branches.update', $branch) }}" class="mt-6">
        @csrf
        @method('PUT')
        @include('gestion.admin.branches._form')
    </form>
@endsection
