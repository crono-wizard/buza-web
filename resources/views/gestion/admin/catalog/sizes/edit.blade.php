@extends('layouts.app')

@section('title', 'Editar tamaño · BUZA Gestión')

@section('page')
    <h1 class="text-2xl font-semibold text-slate-900">Editar {{ $size->name }}</h1>
    <form method="POST" action="{{ route('admin.sizes.update', $size) }}" class="mt-6">
        @csrf
        @method('PUT')
        @include('gestion.admin.catalog.sizes._form')
    </form>
@endsection
