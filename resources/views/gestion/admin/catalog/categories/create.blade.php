@extends('layouts.app')

@section('title', 'Nueva categoría · BUZA Gestión')

@section('page')
    <h1 class="text-2xl font-semibold text-slate-900">Nueva categoría</h1>
    <form method="POST" action="{{ route('admin.categories.store') }}" class="mt-6">
        @csrf
        @include('gestion.admin.catalog.categories._form')
    </form>
@endsection
