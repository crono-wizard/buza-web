@extends('layouts.app')

@section('title', 'Editar categoría · BUZA Gestión')

@section('page')
    <h1 class="text-2xl font-semibold text-slate-900">Editar categoría</h1>
    <form method="POST" action="{{ route('admin.categories.update', $category) }}" class="mt-6">
        @csrf
        @method('PUT')
        @include('gestion.admin.catalog.categories._form')
    </form>
@endsection
