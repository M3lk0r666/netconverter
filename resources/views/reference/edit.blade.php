@extends('layouts.admin')

@section('title', 'Editar Referencia')

@section('content')
<div class="p-6 max-w-5xl">

    <div class="mb-6">
        <a href="{{ route('admin.reference.show', $reference) }}" class="text-sm text-blue-600 hover:text-blue-800 flex items-center gap-1">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/>
            </svg>
            Volver
        </a>
        <h1 class="text-2xl font-bold text-gray-900 dark:text-white mt-2">Editar: {{ $reference->name }}</h1>
    </div>

    @if($errors->any())
        <div class="mb-4 p-4 bg-red-50 border border-red-200 text-red-700 rounded-lg text-sm">
            <ul class="list-disc list-inside space-y-1">
                @foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach
            </ul>
        </div>
    @endif

    <form method="POST" action="{{ route('admin.reference.update', $reference) }}" class="space-y-6">
        @csrf @method('PUT')

        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-6">
            <h2 class="text-base font-semibold text-gray-700 dark:text-gray-300 mb-4">Identificación</h2>
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
                <div class="lg:col-span-2">
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Nombre descriptivo *</label>
                    <input type="text" name="name" value="{{ old('name', $reference->name) }}"
                           class="w-full rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-sm focus:ring-blue-500 focus:border-blue-500">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Fabricante origen *</label>
                    <select name="vendor" class="w-full rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-sm focus:ring-blue-500 focus:border-blue-500">
                        @foreach(['cisco'=>'Cisco IOS / IOS-XE','cisco-nxos'=>'Cisco NX-OS','huawei'=>'Huawei VRP','extreme'=>'Extreme EXOS (origen)','hp'=>'HP ProCurve / Aruba'] as $val => $lbl)
                            <option value="{{ $val }}" {{ old('vendor', $reference->vendor) === $val ? 'selected' : '' }}>{{ $lbl }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Rol del equipo *</label>
                    <select name="role" class="w-full rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-sm focus:ring-blue-500 focus:border-blue-500">
                        @foreach(['access'=>'Acceso','distribution'=>'Distribución','core'=>'Core','stack'=>'Stack de acceso','collapsed-core'=>'Core colapsado'] as $val => $lbl)
                            <option value="{{ $val }}" {{ old('role', $reference->role) === $val ? 'selected' : '' }}>{{ $lbl }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mt-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Tipo de equipo</label>
                    <select name="equipment_type" class="w-full rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-sm focus:ring-blue-500 focus:border-blue-500">
                        @foreach(['standalone'=>'Standalone','stack'=>'Stack','distribution'=>'Distribución','core'=>'Core','border'=>'Border'] as $val => $lbl)
                            <option value="{{ $val }}" {{ old('equipment_type', $reference->equipment_type) === $val ? 'selected' : '' }}>{{ $lbl }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Tags de features</label>
                    @php
                        $availableFeatures = \App\Services\ExosCommandDictionary::availableFeatures();
                        $currentTags = old('tags', $reference->tags ?? []);
                    @endphp
                    <div class="flex flex-wrap gap-2 mt-1">
                        @foreach($availableFeatures as $key => $label)
                            <label class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full border border-gray-200 text-xs cursor-pointer
                                          {{ in_array($key, (array)$currentTags) ? 'bg-blue-100 border-blue-300 text-blue-800' : 'bg-gray-50 text-gray-600' }}">
                                <input type="checkbox" name="tags[]" value="{{ $key }}"
                                       {{ in_array($key, (array)$currentTags) ? 'checked' : '' }}
                                       class="accent-blue-600" style="width:12px;height:12px">
                                {{ $label }}
                            </label>
                        @endforeach
                    </div>
                </div>
            </div>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-6">
                <label class="block text-sm font-semibold text-gray-700 dark:text-gray-300 mb-2">Configuración Original *</label>
                <textarea name="source_config" rows="20"
                          class="w-full rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-xs font-mono focus:ring-blue-500 focus:border-blue-500">{{ old('source_config', $reference->source_config) }}</textarea>
            </div>
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-6">
                <label class="block text-sm font-semibold text-gray-700 dark:text-gray-300 mb-2">Configuración EXOS Destino *</label>
                <textarea name="target_config" rows="20"
                          class="w-full rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-xs font-mono focus:ring-blue-500 focus:border-blue-500">{{ old('target_config', $reference->target_config) }}</textarea>
            </div>
        </div>

        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-6">
            <label class="block text-sm font-semibold text-gray-700 dark:text-gray-300 mb-2">Notas del ingeniero</label>
            <textarea name="notes" rows="4"
                      class="w-full rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-sm focus:ring-blue-500 focus:border-blue-500">{{ old('notes', $reference->notes) }}</textarea>
        </div>

        <div class="flex justify-end gap-3">
            <a href="{{ route('admin.reference.show', $reference) }}"
               class="px-5 py-2 rounded-lg border border-gray-300 text-gray-700 text-sm hover:bg-gray-50 transition">Cancelar</a>
            <button type="submit"
                    class="px-6 py-2 rounded-lg bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold transition">
                Guardar cambios
            </button>
        </div>
    </form>

</div>
@endsection
