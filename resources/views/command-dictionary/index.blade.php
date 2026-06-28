@extends('layouts.admin')

@section('title', 'Diccionario de Comandos')

@section('content')
<div class="p-6">

    {{-- Header --}}
    <div class="flex items-center justify-between mb-6">
        <div>
            <h1 class="text-2xl font-bold text-gray-900 dark:text-white">Diccionario de Comandos</h1>
            <p class="text-sm text-gray-500 mt-1">
                Comandos por fabricante destino que se inyectan al prompt para garantizar sintaxis correcta.
            </p>
        </div>
        <a href="{{ route('admin.command-dictionary.create', ['vendor' => $vendor]) }}"
           class="inline-flex items-center gap-2 bg-blue-600 hover:bg-blue-700 text-white text-sm font-medium px-4 py-2 rounded-lg transition">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
            </svg>
            Nuevo Comando
        </a>
    </div>

    {{-- Flash --}}
    @if(session('success'))
        <div class="mb-4 p-4 bg-green-50 border border-green-200 text-green-800 rounded-lg text-sm">
            {{ session('success') }}
        </div>
    @endif

    {{-- Tabs por vendor --}}
    <div class="flex gap-1 mb-6 border-b border-gray-200 dark:border-gray-700">
        @foreach($vendors as $key => $label)
            <a href="{{ route('admin.command-dictionary.index', ['vendor' => $key]) }}"
               class="px-4 py-2 text-sm font-medium rounded-t-lg border border-b-0 transition
                      {{ $vendor === $key
                         ? 'bg-white dark:bg-gray-800 border-gray-200 dark:border-gray-700 text-blue-600'
                         : 'bg-gray-50 dark:bg-gray-900 border-transparent text-gray-500 hover:text-gray-700' }}">
                {{ $label }}
            </a>
        @endforeach
    </div>

    {{-- Stats --}}
    <div class="grid grid-cols-2 md:grid-cols-3 gap-4 mb-6">
        <div class="bg-white dark:bg-gray-800 rounded-lg border border-gray-200 dark:border-gray-700 p-4 text-center">
            <div class="text-2xl font-bold text-blue-600">{{ $groupedByCategory->flatten()->count() }}</div>
            <div class="text-xs text-gray-500 mt-1">Total entradas</div>
        </div>
        <div class="bg-white dark:bg-gray-800 rounded-lg border border-gray-200 dark:border-gray-700 p-4 text-center">
            <div class="text-2xl font-bold text-green-600">{{ $totalActive }}</div>
            <div class="text-xs text-gray-500 mt-1">Activas en prompt</div>
        </div>
        <div class="bg-white dark:bg-gray-800 rounded-lg border border-gray-200 dark:border-gray-700 p-4 text-center">
            <div class="text-2xl font-bold text-purple-600">{{ $groupedByCategory->count() }}</div>
            <div class="text-xs text-gray-500 mt-1">Categorías</div>
        </div>
    </div>

    @if($groupedByCategory->isEmpty())
        <div class="bg-white dark:bg-gray-800 rounded-xl border border-dashed border-gray-300 dark:border-gray-600 p-12 text-center">
            <p class="text-gray-500 font-medium">No hay comandos para este fabricante todavía</p>
            <p class="text-gray-400 text-sm mt-1">
                El sistema usará el diccionario estático integrado. Agrega entradas aquí para sobrescribirlo o ampliarlo.
            </p>
            <a href="{{ route('admin.command-dictionary.create', ['vendor' => $vendor]) }}"
               class="inline-block mt-4 bg-blue-600 hover:bg-blue-700 text-white text-sm px-5 py-2 rounded-lg transition">
                Agregar primer comando
            </a>
        </div>
    @else
        <div class="space-y-6">
            @foreach($groupedByCategory as $category => $entries)
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 overflow-hidden">
                <div class="px-5 py-3 bg-gray-50 dark:bg-gray-700 border-b border-gray-200 dark:border-gray-600 flex items-center justify-between">
                    <h2 class="text-sm font-semibold text-gray-700 dark:text-gray-300 uppercase tracking-wider">
                        {{ $category }}
                        <span class="ml-2 text-xs font-normal text-gray-400">({{ $entries->count() }} entradas)</span>
                    </h2>
                </div>
                <table class="w-full text-sm">
                    <thead class="bg-gray-50/50 dark:bg-gray-700/50">
                        <tr>
                            <th class="px-4 py-2 text-left text-xs font-medium text-gray-400 w-1/4">Intención</th>
                            <th class="px-4 py-2 text-left text-xs font-medium text-gray-400">Comando / Sintaxis</th>
                            <th class="px-4 py-2 text-left text-xs font-medium text-gray-400 w-1/5">Notas</th>
                            <th class="px-4 py-2 text-center text-xs font-medium text-gray-400 w-20">Estado</th>
                            <th class="px-4 py-2 w-24"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                        @foreach($entries as $entry)
                        <tr class="hover:bg-gray-50 dark:hover:bg-gray-750 {{ !$entry->active ? 'opacity-50' : '' }}">
                            <td class="px-4 py-3 text-gray-700 dark:text-gray-300 text-xs align-top">
                                {{ $entry->intent }}
                            </td>
                            <td class="px-4 py-3 align-top">
                                <pre class="text-xs font-mono text-gray-800 dark:text-gray-200 whitespace-pre-wrap bg-gray-50 dark:bg-gray-900 p-2 rounded">{{ $entry->command }}</pre>
                            </td>
                            <td class="px-4 py-3 text-xs text-gray-500 align-top">{{ $entry->notes }}</td>
                            <td class="px-4 py-3 text-center align-top">
                                <form method="POST" action="{{ route('admin.command-dictionary.toggle-active', $entry) }}">
                                    @csrf @method('PATCH')
                                    <button type="submit"
                                            class="text-xs px-2 py-0.5 rounded-full font-semibold
                                                   {{ $entry->active ? 'bg-green-100 text-green-700' : 'bg-gray-100 text-gray-500' }}">
                                        {{ $entry->active ? 'Activo' : 'Inactivo' }}
                                    </button>
                                </form>
                            </td>
                            <td class="px-4 py-3 align-top">
                                <div class="flex items-center gap-2 justify-end">
                                    <a href="{{ route('admin.command-dictionary.edit', $entry) }}"
                                       class="text-amber-500 hover:text-amber-700 text-xs font-medium">Editar</a>
                                    <form method="POST" action="{{ route('admin.command-dictionary.destroy', $entry) }}"
                                          onsubmit="return confirm('¿Eliminar este comando?')">
                                        @csrf @method('DELETE')
                                        <button type="submit" class="text-red-400 hover:text-red-600 text-xs">Eliminar</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @endforeach
        </div>
    @endif

</div>
@endsection
