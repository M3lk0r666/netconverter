@extends('layouts.admin')

@section('title', 'Biblioteca de Referencias RAG')

@section('content')
<div class="p-6">

    {{-- Header --}}
    <div class="flex items-center justify-between mb-6">
        <div>
            <h1 class="text-2xl font-bold text-gray-900 dark:text-white">Biblioteca de Referencias RAG</h1>
            <p class="text-sm text-gray-500 mt-1">
                Configuraciones validadas manualmente que se inyectan como contexto en cada conversión.
            </p>
        </div>
        <a href="{{ route('admin.reference.create') }}"
           class="inline-flex items-center gap-2 bg-blue-600 hover:bg-blue-700 text-white text-sm font-medium px-4 py-2 rounded-lg transition">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
            </svg>
            Nueva Referencia
        </a>
    </div>

    {{-- Flash messages --}}
    @if(session('success'))
        <div class="mb-4 p-4 bg-green-50 border border-green-200 text-green-800 rounded-lg text-sm">
            {{ session('success') }}
        </div>
    @endif

    {{-- Stats --}}
    @php
        $total  = $references->count();
        $active = $references->where('active', true)->count();
        $byVendor = $references->groupBy('vendor');
    @endphp
    <div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6">
        <div class="bg-white dark:bg-gray-800 rounded-lg border border-gray-200 dark:border-gray-700 p-4 text-center">
            <div class="text-2xl font-bold text-blue-600">{{ $total }}</div>
            <div class="text-xs text-gray-500 mt-1">Total referencias</div>
        </div>
        <div class="bg-white dark:bg-gray-800 rounded-lg border border-gray-200 dark:border-gray-700 p-4 text-center">
            <div class="text-2xl font-bold text-green-600">{{ $active }}</div>
            <div class="text-xs text-gray-500 mt-1">Activas (en RAG)</div>
        </div>
        <div class="bg-white dark:bg-gray-800 rounded-lg border border-gray-200 dark:border-gray-700 p-4 text-center">
            <div class="text-2xl font-bold text-purple-600">{{ $byVendor->count() }}</div>
            <div class="text-xs text-gray-500 mt-1">Fabricantes cubiertos</div>
        </div>
        <div class="bg-white dark:bg-gray-800 rounded-lg border border-gray-200 dark:border-gray-700 p-4 text-center">
            <div class="text-2xl font-bold text-orange-600">{{ $references->groupBy('role')->count() }}</div>
            <div class="text-xs text-gray-500 mt-1">Roles cubiertos</div>
        </div>
    </div>

    {{-- Table --}}
    @if($references->isEmpty())
        <div class="bg-white dark:bg-gray-800 rounded-xl border border-dashed border-gray-300 dark:border-gray-600 p-12 text-center">
            <svg class="w-12 h-12 text-gray-300 mx-auto mb-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"
                      d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414A1 1 0 0119 9.414V19a2 2 0 01-2 2z"/>
            </svg>
            <p class="text-gray-500 font-medium">No hay referencias cargadas aún</p>
            <p class="text-gray-400 text-sm mt-1">Sube tu primera conversión validada para mejorar los resultados del modelo.</p>
            <a href="{{ route('admin.reference.create') }}"
               class="inline-block mt-4 bg-blue-600 hover:bg-blue-700 text-white text-sm px-5 py-2 rounded-lg transition">
                Subir primera referencia
            </a>
        </div>
    @else
        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 overflow-hidden">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 dark:bg-gray-700 border-b border-gray-200 dark:border-gray-600">
                    <tr>
                        <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase tracking-wider">Nombre</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase tracking-wider">Fabricante</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase tracking-wider">Rol</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase tracking-wider">Estado RAG</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase tracking-wider">Fecha</th>
                        <th class="px-4 py-3 text-right text-xs font-semibold text-gray-500 uppercase tracking-wider">Acciones</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200 dark:divide-gray-700">
                    @foreach($references as $ref)
                    <tr class="hover:bg-gray-50 dark:hover:bg-gray-750 transition">
                        <td class="px-4 py-3 font-medium text-gray-900 dark:text-white">
                            <a href="{{ route('admin.reference.show', $ref) }}" class="hover:text-blue-600">{{ $ref->name }}</a>
                        </td>
                        <td class="px-4 py-3 text-gray-600 dark:text-gray-300">{{ $ref->vendor_label }}</td>
                        <td class="px-4 py-3">
                            <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-blue-100 text-blue-800">
                                {{ $ref->role_label }}
                            </span>
                        </td>
                        <td class="px-4 py-3">
                            <form method="POST" action="{{ route('admin.reference.toggle-active', $ref) }}" class="inline">
                                @csrf @method('PATCH')
                                <button type="submit"
                                        class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-xs font-semibold transition
                                               {{ $ref->active
                                                  ? 'bg-green-100 text-green-800 hover:bg-green-200'
                                                  : 'bg-gray-100 text-gray-500 hover:bg-gray-200' }}">
                                    @if($ref->active)
                                        <span class="w-1.5 h-1.5 rounded-full bg-green-500 inline-block"></span> Activa
                                    @else
                                        <span class="w-1.5 h-1.5 rounded-full bg-gray-400 inline-block"></span> Inactiva
                                    @endif
                                </button>
                            </form>
                        </td>
                        <td class="px-4 py-3 text-gray-400 text-xs">{{ $ref->created_at->format('d/m/Y') }}</td>
                        <td class="px-4 py-3 text-right">
                            <div class="flex items-center justify-end gap-2">
                                <a href="{{ route('admin.reference.show', $ref) }}"
                                   class="text-blue-500 hover:text-blue-700 text-xs font-medium">Ver</a>
                                <a href="{{ route('admin.reference.edit', $ref) }}"
                                   class="text-amber-500 hover:text-amber-700 text-xs font-medium">Editar</a>
                                <form method="POST" action="{{ route('admin.reference.destroy', $ref) }}"
                                      onsubmit="return confirm('¿Eliminar esta referencia?')" class="inline">
                                    @csrf @method('DELETE')
                                    <button type="submit"
                                            class="text-red-500 hover:text-red-700 text-xs font-medium">Eliminar</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

</div>
@endsection
