@extends('layouts.app')

@section('title', 'Editar producto · BUZA Gestión')

@section('page')
    <h1 class="text-2xl font-semibold text-slate-900">Editar {{ $product->name }}</h1>
    <form method="POST" action="{{ route('admin.products.update', $product) }}" class="mt-6">
        @csrf
        @method('PUT')
        @include('gestion.admin.catalog.products._form')
    </form>
@endsection
