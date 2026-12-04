@extends('layouts.app')

@section('title', 'Nuevo producto · BUZA Gestión')

@section('page')
    <h1 class="text-2xl font-semibold text-slate-900">Nuevo producto</h1>
    <form method="POST" action="{{ route('admin.products.store') }}" class="mt-6">
        @csrf
        @include('gestion.admin.catalog.products._form')
    </form>
@endsection
