{{--
    Partial compartido por create.blade.php y edit.blade.php
    Variables esperadas:
      $entry         — instancia de CommandEntry o null (para crear)
      $vendors       — array ['exos' => 'Extreme EXOS', ...]
      $defaultVendor — vendor pre-seleccionado
--}}
@php
    $val = fn(string $field) => old($field, $entry?->{$field} ?? '');
@endphp

<div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-6 space-y-5">

    {{-- Vendor destino --}}
    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
        <div>
            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">
                Fabricante destino <span class="text-red-500">*</span>
            </label>
            <select name="vendor_target"
                    class="w-full rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-sm focus:ring-blue-500 focus:border-blue-500">
                @foreach($vendors as $key => $label)
                    <option value="{{ $key }}" {{ old('vendor_target', $defaultVendor) === $key ? 'selected' : '' }}>
                        {{ $label }}
                    </option>
                @endforeach
            </select>
            <p class="text-xs text-gray-400 mt-1">¿Para qué equipo/OS es este comando?</p>
        </div>

        <div>
            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">
                Categoría <span class="text-red-500">*</span>
            </label>
            <input type="text" name="category" value="{{ $val('category') }}"
                   placeholder="Ej: vlans, lacp_lag, stp, routing_l3..."
                   list="category-suggestions"
                   class="w-full rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-sm focus:ring-blue-500 focus:border-blue-500">
            <datalist id="category-suggestions">
                <option value="vlans">
                <option value="ports_access">
                <option value="ports_trunk">
                <option value="stacking">
                <option value="lacp_lag">
                <option value="stp">
                <option value="routing_l3">
                <option value="management">
                <option value="security">
                <option value="qos">
                <option value="mlag">
            </datalist>
            <p class="text-xs text-gray-400 mt-1">Agrupa comandos del mismo tipo funcional. Usa snake_case.</p>
        </div>
    </div>

    {{-- Intención --}}
    <div>
        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">
            Intención / descripción <span class="text-red-500">*</span>
        </label>
        <input type="text" name="intent" value="{{ $val('intent') }}"
               placeholder="Ej: Agregar puertos untagged a una VLAN"
               maxlength="150"
               class="w-full rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-sm focus:ring-blue-500 focus:border-blue-500">
        <p class="text-xs text-gray-400 mt-1">Qué hace este comando en palabras claras. El modelo lo usa para entender cuándo aplicarlo.</p>
    </div>

    {{-- Comando --}}
    <div>
        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">
            Sintaxis del comando <span class="text-red-500">*</span>
        </label>
        <textarea name="command" rows="5"
                  placeholder="configure vlan &lt;nombre_vlan&gt; add ports &lt;puerto&gt; untagged"
                  class="w-full rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-sm font-mono focus:ring-blue-500 focus:border-blue-500">{{ $val('command') }}</textarea>
        <p class="text-xs text-gray-400 mt-1">
            Usa <code>&lt;NOMBRE&gt;</code> para placeholders que el modelo debe reemplazar.
            Puedes incluir múltiples líneas si el comando requiere secuencia.
        </p>
    </div>

    {{-- Notas --}}
    <div>
        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">
            Notas / advertencias
        </label>
        <textarea name="notes" rows="3"
                  placeholder="Ej: Solo válido desde EXOS 22.3. Reemplaza el comando legacy 'set port...' "
                  class="w-full rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-sm focus:ring-blue-500 focus:border-blue-500">{{ $val('notes') }}</textarea>
    </div>

    {{-- Activo --}}
    <div class="flex items-center gap-3">
        <input type="hidden" name="active" value="0">
        <input type="checkbox" id="active-check" name="active" value="1"
               {{ old('active', $entry?->active ?? true) ? 'checked' : '' }}
               class="w-4 h-4 rounded border-gray-300 text-blue-600 focus:ring-blue-500">
        <label for="active-check" class="text-sm text-gray-700 dark:text-gray-300">
            Activo — incluir en el prompt durante conversiones
        </label>
    </div>

</div>
