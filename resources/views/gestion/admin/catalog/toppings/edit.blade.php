@extends('layouts.app')

@section('title', 'Editar topping · BUZA Gestión')

@section('page')
    <h1 class="text-2xl font-semibold text-slate-900">Editar {{ $topping->name }}</h1>
    <form method="POST" action="{{ route('admin.toppings.update', $topping) }}" class="mt-6">
        @csrf
        @method('PUT')
        @include('gestion.admin.catalog.toppings._form')
    </form>
@endsection
