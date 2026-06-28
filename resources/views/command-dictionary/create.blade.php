@extends('layouts.admin')

@section('title', 'Nuevo Comando')

@section('content')
<div class="p-6 max-w-3xl">

    <div class="mb-6">
        <a href="{{ route('admin.command-dictionary.index', ['vendor' => $defaultVendor]) }}"
           class="text-sm text-blue-600 hover:text-blue-800 flex items-center gap-1">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/>
            </svg>
            Volver al diccionario
        </a>
        <h1 class="text-2xl font-bold text-gray-900 dark:text-white mt-2">Nuevo Comando</h1>
        <p class="text-sm text-gray-500 mt-1">
            Los comandos que agregues aquí se inyectarán en el prompt junto al diccionario estático.
        </p>
    </div>

    @if($errors->any())
        <div class="mb-4 p-4 bg-red-50 border border-red-200 text-red-700 rounded-lg text-sm">
            @foreach($errors->all() as $error)<div>• {{ $error }}</div>@endforeach
        </div>
    @endif

    <form method="POST" action="{{ route('admin.command-dictionary.store') }}" class="space-y-5">
        @csrf
        @include('command-dictionary._form', ['entry' => null, 'defaultVendor' => $defaultVendor])

        <div class="flex justify-end gap-3">
            <a href="{{ route('admin.command-dictionary.index', ['vendor' => $defaultVendor]) }}"
               class="px-5 py-2 rounded-lg border border-gray-300 text-gray-700 text-sm hover:bg-gray-50 transition">
                Cancelar
            </a>
            <button type="submit"
                    class="px-6 py-2 rounded-lg bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold transition">
                Guardar Comando
            </button>
        </div>
    </form>

</div>
@endsection
