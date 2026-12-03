@extends('layouts.app')

@section('title', 'Nuevo tamaño · BUZA Gestión')

@section('page')
    <h1 class="text-2xl font-semibold text-slate-900">Nuevo tamaño</h1>
    <form method="POST" action="{{ route('admin.sizes.store') }}" class="mt-6">
        @csrf
        @include('gestion.admin.catalog.sizes._form')
    </form>
@endsection
