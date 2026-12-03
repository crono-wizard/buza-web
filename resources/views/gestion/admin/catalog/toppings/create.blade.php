@extends('layouts.app')

@section('title', 'Nuevo topping · BUZA Gestión')

@section('page')
    <h1 class="text-2xl font-semibold text-slate-900">Nuevo topping</h1>
    <form method="POST" action="{{ route('admin.toppings.store') }}" class="mt-6">
        @csrf
        @include('gestion.admin.catalog.toppings._form')
    </form>
@endsection
