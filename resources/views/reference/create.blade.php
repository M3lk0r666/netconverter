@extends('layouts.admin')

@section('title', 'Nueva Referencia RAG')

@section('content')
<div class="p-6 max-w-5xl">

    <div class="mb-6">
        <a href="{{ route('admin.reference.index') }}" class="text-sm text-blue-600 hover:text-blue-800 flex items-center gap-1">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/>
            </svg>
            Volver a la biblioteca
        </a>
        <h1 class="text-2xl font-bold text-gray-900 dark:text-white mt-2">Nueva Referencia Validada</h1>
        <p class="text-sm text-gray-500 mt-1">
            Sube un par de configuraciones (origen + EXOS destino) que hayas revisado y validado manualmente.
            Serán usadas como contexto RAG en futuras conversiones del mismo fabricante y rol.
        </p>
    </div>

    @if($errors->any())
        <div class="mb-4 p-4 bg-red-50 border border-red-200 text-red-700 rounded-lg text-sm">
            <ul class="list-disc list-inside space-y-1">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="POST" action="{{ route('admin.reference.store') }}" class="space-y-6">
        @csrf

        {{-- Nombre + Vendor + Rol --}}
        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-6">
            <h2 class="text-base font-semibold text-gray-700 dark:text-gray-300 mb-4">Identificación</h2>
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
                <div class="lg:col-span-2">
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Nombre descriptivo *</label>
                    <input type="text" name="name" value="{{ old('name') }}"
                           placeholder="Ej: SW-ACCESS-CISCO-24P-STACK"
                           class="w-full rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-sm focus:ring-blue-500 focus:border-blue-500">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Fabricante origen *</label>
                    <select name="vendor"
                            class="w-full rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-sm focus:ring-blue-500 focus:border-blue-500">
                        <option value="">Seleccionar...</option>
                        <option value="cisco-ios"    {{ old('vendor') === 'cisco-ios'    ? 'selected' : '' }}>Cisco IOS / IOS-XE</option>
                        <option value="cisco-nxos"   {{ old('vendor') === 'cisco-nxos'   ? 'selected' : '' }}>Cisco NX-OS</option>
                        <option value="huawei-vrp"   {{ old('vendor') === 'huawei-vrp'   ? 'selected' : '' }}>Huawei VRP</option>
                        <option value="extreme-exos" {{ old('vendor') === 'extreme-exos' ? 'selected' : '' }}>Extreme EXOS (origen)</option>
                        <option value="aruba-oscx"   {{ old('vendor') === 'aruba-oscx'   ? 'selected' : '' }}>Aruba OS-CX</option>
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Rol del equipo *</label>
                    <select name="role"
                            class="w-full rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-sm focus:ring-blue-500 focus:border-blue-500">
                        <option value="">Seleccionar...</option>
                        <option value="access"         {{ old('role') === 'access'         ? 'selected' : '' }}>Acceso</option>
                        <option value="distribution"   {{ old('role') === 'distribution'   ? 'selected' : '' }}>Distribución</option>
                        <option value="core"           {{ old('role') === 'core'           ? 'selected' : '' }}>Core</option>
                        <option value="stack"          {{ old('role') === 'stack'          ? 'selected' : '' }}>Stack de acceso</option>
                        <option value="collapsed-core" {{ old('role') === 'collapsed-core' ? 'selected' : '' }}>Core colapsado</option>
                    </select>
                </div>
            </div>
            {{-- Tipo de equipo + Tags --}}
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mt-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Tipo de equipo</label>
                    <select name="equipment_type"
                            class="w-full rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-sm focus:ring-blue-500 focus:border-blue-500">
                        <option value="standalone" {{ old('equipment_type','standalone') === 'standalone' ? 'selected' : '' }}>Standalone</option>
                        <option value="stack"      {{ old('equipment_type') === 'stack'        ? 'selected' : '' }}>Stack</option>
                        <option value="distribution" {{ old('equipment_type') === 'distribution' ? 'selected' : '' }}>Distribución</option>
                        <option value="core"       {{ old('equipment_type') === 'core'         ? 'selected' : '' }}>Core</option>
                        <option value="border"     {{ old('equipment_type') === 'border'       ? 'selected' : '' }}>Border</option>
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">
                        Tags de features <span class="font-normal text-gray-400">(selecciona las que aplican)</span>
                    </label>
                    @php $availableFeatures = \App\Services\ExosCommandDictionary::availableFeatures(); $oldTags = old('tags', []); @endphp
                    <div class="flex flex-wrap gap-2 mt-1">
                        @foreach($availableFeatures as $key => $label)
                            <label class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full border border-gray-200 text-xs cursor-pointer
                                          {{ in_array($key, (array)$oldTags) ? 'bg-blue-100 border-blue-300 text-blue-800' : 'bg-gray-50 text-gray-600' }}">
                                <input type="checkbox" name="tags[]" value="{{ $key }}"
                                       {{ in_array($key, (array)$oldTags) ? 'checked' : '' }}
                                       class="accent-blue-600" style="width:12px;height:12px">
                                {{ $label }}
                            </label>
                        @endforeach
                    </div>
                </div>
            </div>
        </div>

        {{-- Configs --}}
        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-6">
                <label class="block text-sm font-semibold text-gray-700 dark:text-gray-300 mb-2">
                    Configuración Original (origen) *
                </label>
                <p class="text-xs text-gray-400 mb-3">Pega la config del equipo de origen tal como la obtuviste del equipo.</p>
                <textarea name="source_config" rows="20"
                          placeholder="! Cisco IOS&#10;hostname SW-ACCESS-01&#10;..."
                          class="w-full rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-xs font-mono focus:ring-blue-500 focus:border-blue-500">{{ old('source_config') }}</textarea>
            </div>
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-6">
                <label class="block text-sm font-semibold text-gray-700 dark:text-gray-300 mb-2">
                    Configuración EXOS Destino (validada) *
                </label>
                <p class="text-xs text-gray-400 mb-3">Pega la config EXOS que tú mismo generaste y verificaste línea por línea.</p>
                <textarea name="target_config" rows="20"
                          placeholder="# Hostname&#10;configure snmp sysName &quot;SW-ACCESS-01&quot;&#10;..."
                          class="w-full rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-xs font-mono focus:ring-blue-500 focus:border-blue-500">{{ old('target_config') }}</textarea>
            </div>
        </div>

        {{-- Notas --}}
        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-6">
            <label class="block text-sm font-semibold text-gray-700 dark:text-gray-300 mb-2">
                Notas del ingeniero <span class="font-normal text-gray-400">(opcional)</span>
            </label>
            <p class="text-xs text-gray-400 mb-3">Cualquier particularidad de esta conversión: decisiones tomadas, advertencias, configuración especial.</p>
            <textarea name="notes" rows="4"
                      placeholder="Ej: Se omitieron ACLs de gestión legacy. MSTP configurado con región 'DEFAULT'. LACP en modo passive..."
                      class="w-full rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-sm focus:ring-blue-500 focus:border-blue-500">{{ old('notes') }}</textarea>
        </div>

        <div class="flex justify-end gap-3">
            <a href="{{ route('admin.reference.index') }}"
               class="px-5 py-2 rounded-lg border border-gray-300 text-gray-700 text-sm hover:bg-gray-50 transition">
                Cancelar
            </a>
            <button type="submit"
                    class="px-6 py-2 rounded-lg bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold transition">
                Guardar Referencia Validada
            </button>
        </div>
    </form>

</div>
@endsection
