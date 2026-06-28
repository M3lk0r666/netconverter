@extends('layouts.admin')

@section('title', 'Referencia: ' . $reference->name)

@section('content')
<div class="p-6 max-w-6xl">

    <div class="flex items-start justify-between mb-6">
        <div>
            <a href="{{ route('admin.reference.index') }}" class="text-sm text-blue-600 hover:text-blue-800 flex items-center gap-1 mb-2">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/>
                </svg>
                Biblioteca de Referencias
            </a>
            <h1 class="text-2xl font-bold text-gray-900 dark:text-white">{{ $reference->name }}</h1>
            <div class="flex items-center gap-3 mt-2">
                <span class="text-sm text-gray-500">{{ $reference->vendor_label }}</span>
                <span class="text-gray-300">·</span>
                <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-blue-100 text-blue-800">
                    {{ $reference->role_label }}
                </span>
                <span class="text-gray-300">·</span>
                <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-purple-100 text-purple-800">
                    {{ $reference->equipment_type_label }}
                </span>
                @if($reference->tags && count($reference->tags))
                    <span class="text-gray-300">·</span>
                    <div class="flex flex-wrap gap-1">
                        @foreach($reference->tags as $tag)
                            <span class="inline-flex items-center px-2 py-0.5 rounded text-xs bg-gray-100 text-gray-600">{{ $tag }}</span>
                        @endforeach
                    </div>
                @endif
                <span class="text-gray-300">·</span>
                @if($reference->active)
                    <span class="inline-flex items-center gap-1 text-xs font-semibold text-green-700">
                        <span class="w-1.5 h-1.5 rounded-full bg-green-500 inline-block"></span> Activa en RAG
                    </span>
                @else
                    <span class="inline-flex items-center gap-1 text-xs font-semibold text-gray-400">
                        <span class="w-1.5 h-1.5 rounded-full bg-gray-400 inline-block"></span> Inactiva
                    </span>
                @endif
            </div>
        </div>
        <div class="flex items-center gap-2">
            <form method="POST" action="{{ route('admin.reference.toggle-active', $reference) }}">
                @csrf @method('PATCH')
                <button type="submit"
                        class="px-4 py-2 rounded-lg text-sm font-medium transition border
                               {{ $reference->active
                                  ? 'border-gray-300 text-gray-600 hover:bg-gray-50'
                                  : 'border-green-300 text-green-700 hover:bg-green-50' }}">
                    {{ $reference->active ? 'Desactivar de RAG' : 'Activar para RAG' }}
                </button>
            </form>
            <a href="{{ route('admin.reference.edit', $reference) }}"
               class="px-4 py-2 rounded-lg text-sm font-medium bg-amber-500 hover:bg-amber-600 text-white transition">
                Editar
            </a>
            <form method="POST" action="{{ route('admin.reference.destroy', $reference) }}"
                  onsubmit="return confirm('¿Eliminar esta referencia?')">
                @csrf @method('DELETE')
                <button type="submit"
                        class="px-4 py-2 rounded-lg text-sm font-medium bg-red-500 hover:bg-red-600 text-white transition">
                    Eliminar
                </button>
            </form>
        </div>
    </div>

    @if($reference->notes)
    <div class="mb-6 p-4 bg-amber-50 border border-amber-200 rounded-lg text-sm text-amber-800">
        <strong>Notas del ingeniero:</strong> {{ $reference->notes }}
    </div>
    @endif

    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 overflow-hidden">
            <div class="px-4 py-3 border-b border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-700">
                <h2 class="text-sm font-semibold text-gray-700 dark:text-gray-300">Configuración Original</h2>
            </div>
            <pre class="p-4 text-xs font-mono text-gray-700 dark:text-gray-300 overflow-auto max-h-[600px]">{{ $reference->source_config }}</pre>
        </div>
        <div class="bg-white dark:bg-gray-800 rounded-xl border border-green-200 dark:border-green-800 overflow-hidden">
            <div class="px-4 py-3 border-b border-green-200 dark:border-green-800 bg-green-50 dark:bg-green-900">
                <h2 class="text-sm font-semibold text-green-800 dark:text-green-200">Configuración EXOS Validada</h2>
            </div>
            <pre class="p-4 text-xs font-mono text-gray-700 dark:text-gray-300 overflow-auto max-h-[600px]">{{ $reference->target_config }}</pre>
        </div>
    </div>

</div>
@endsection
