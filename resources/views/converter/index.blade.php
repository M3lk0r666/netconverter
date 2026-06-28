@extends('layouts.admin')
@section('title', 'Convertidor')

@push('styles')
    @include('layouts.includes.converter-styles')
@endpush

@section('content')
    <div class="p-4">

        {{-- ===== Barra de proveedor ===== --}}
        <div style="display:flex;align-items:center;justify-content:flex-end;gap:10px;margin-bottom:16px">
            <div id="provider-badge">
                <span class="dot"></span>
                <span id="provider-label">Verificando...</span>
            </div>
            <select id="provider-select" onchange="setProvider(this.value)"
                style="font-size:12px;padding:4px 8px;border-radius:6px;border:1px solid var(--border);background:#fff;color:var(--text);cursor:pointer">
                <option value="auto">⟳ Auto</option>
                <option value="anthropic">☁ API Anthropic</option>
                <option value="ollama">⬡ Ollama local</option>
            </select>
        </div>

        {{-- ===== Dos columnas principales ===== --}}
        <div class="two-col">

            {{-- ===== COLUMNA IZQUIERDA: Formulario ===== --}}
            <div>
                <div class="card">
                    <h2 style="font-size:16px;font-weight:600;margin-bottom:1rem">Configuración origen</h2>

                    <div class="meta-row">
                        <div>
                            <label class="cv-label" for="vendor">Fabricante origen</label>
                            <select id="vendor"
                                style="width:100%;padding:8px 10px;border:1px solid var(--border);border-radius:6px;font-size:14px;background:var(--bg);color:var(--text)">
                                <option value="cisco-ios">Cisco IOS / IOS-XE</option>
                                <option value="cisco-nxos">Cisco NX-OS</option>
                                <option value="huawei-vrp">Huawei VRP</option>
                                <option value="extreme-exos">Extreme EXOS (origen)</option>
                                <option value="aruba-oscx">Aruba OS-CX</option>
                            </select>
                        </div>
                        <div>
                            <label class="cv-label" for="role">Rol del equipo</label>
                            <select id="role"
                                style="width:100%;padding:8px 10px;border:1px solid var(--border);border-radius:6px;font-size:14px;background:var(--bg);color:var(--text)">
                                <option value="access">Acceso</option>
                                <option value="core">Core</option>
                                <option value="distribution">Distribución</option>
                                <option value="stack">Stack de acceso</option>
                                <option value="collapsed-core">Core colapsado</option>
                            </select>
                        </div>
                    </div>

                    <div style="margin-bottom:12px">
                        <label for="source-config"
                            style="font-size:13px;color:var(--muted);display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:6px;margin-bottom:5px">
                            <span>
                                Configuración original
                                <button onclick="loadExample()"
                                    style="background:none;border:none;color:var(--accent);font-size:12px;cursor:pointer;text-decoration:underline;margin-left:8px">
                                    cargar ejemplo Cisco
                                </button>
                            </span>
                            <button id="clean-btn" onclick="doClean()"
                                style="background:#f0fdf4;border:1px solid #86efac;color:#15803d;font-size:12px;font-weight:600;padding:4px 12px;border-radius:6px;cursor:pointer;display:flex;align-items:center;gap:5px">
                                <span id="clean-spinner"
                                    style="display:none;width:12px;height:12px;border:2px solid #86efac;border-top-color:#15803d;border-radius:50%;animation:cv-spin 0.6s linear infinite"></span>
                                🧹 Depurar configuración
                            </button>
                        </label>
                        <textarea id="source-config" class="code" rows="30"
                            placeholder="Pega aquí el contenido del .cfg o .log del equipo origen..."></textarea>

                        {{-- Panel resultado depuración --}}
                        <div id="clean-report"
                            style="display:none;margin-top:8px;padding:10px 14px;background:#f0fdf4;border:1px solid #86efac;border-radius:8px;font-size:12px;color:#166534">
                            <strong>Depuración completada:</strong>
                            <span id="clean-report-text"></span>
                            <button onclick="undoClean()"
                                style="margin-left:10px;background:none;border:none;color:#dc2626;font-size:11px;cursor:pointer;text-decoration:underline">
                                Deshacer
                            </button>
                        </div>
                    </div>

                    {{-- ===== WIZARD: Contexto pre-conversión ===== --}}
                    <div style="margin-bottom:14px;border:1px solid #e5e7eb;border-radius:10px;overflow:hidden">
                        <button type="button" onclick="toggleWizard()"
                            style="width:100%;display:flex;align-items:center;justify-content:space-between;padding:10px 14px;background:#f9fafb;border:none;cursor:pointer;font-size:13px;font-weight:600;color:#374151">
                            <span>⚙️ Contexto del equipo destino <span
                                    style="font-weight:400;color:#6b7280;font-size:12px">(mejora la precisión)</span></span>
                            <span id="wizard-arrow" style="transition:transform 0.2s;color:#9ca3af">▼</span>
                        </button>
                        <div id="wizard-panel"
                            style="display:none;padding:14px;background:#fff;border-top:1px solid #e5e7eb">

                            {{-- Tipo de equipo + Stack size + Versión --}}
                            <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-bottom:12px">
                                <div>
                                    <label
                                        style="font-size:12px;font-weight:600;color:#374151;margin-bottom:4px;display:block">Tipo
                                        de equipo destino</label>
                                    <select id="ctx-equipment-type" onchange="onEquipmentTypeChange()"
                                        style="width:100%;padding:7px 10px;border:1px solid #d1d5db;border-radius:6px;font-size:13px">
                                        <option value="standalone">Standalone (equipo único)</option>
                                        <option value="stack">Stack (apilado)</option>
                                        <option value="distribution">Distribución</option>
                                        <option value="core">Core</option>
                                        <option value="border">Border</option>
                                    </select>
                                </div>
                                <div id="stack-size-row" style="display:none">
                                    <label
                                        style="font-size:12px;font-weight:600;color:#374151;margin-bottom:4px;display:block">Número
                                        de unidades en stack</label>
                                    <input type="number" id="ctx-stack-size" min="2" max="8" value="2"
                                        style="width:100%;padding:7px 10px;border:1px solid #d1d5db;border-radius:6px;font-size:13px">
                                </div>
                                <div>
                                    <label
                                        style="font-size:12px;font-weight:600;color:#374151;margin-bottom:4px;display:block">Versión
                                        EXOS destino</label>
                                    <select id="ctx-target-version"
                                        style="width:100%;padding:7px 10px;border:1px solid #d1d5db;border-radius:6px;font-size:13px">
                                        <option value="">No especificada</option>
                                        <option value="22.x">22.x (legacy)</option>
                                        <option value="30.x">30.x</option>
                                        <option value="31.x" selected>31.x</option>
                                        <option value="32.x">32.x</option>
                                        <option value="33.x">33.x</option>
                                    </select>
                                </div>
                            </div>

                            {{-- Features activas --}}
                            <div>
                                <label style="font-size:12px;font-weight:600;color:#374151;margin-bottom:8px;display:block">
                                    Features a convertir <span style="font-weight:400;color:#9ca3af">(selecciona las que usa
                                        el equipo origen)</span>
                                </label>
                                <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(180px,1fr));gap:6px">
                                    @php $features = \App\Services\ExosCommandDictionary::availableFeatures(); @endphp
                                    @foreach ($features as $key => $label)
                                        <label
                                            style="display:flex;align-items:center;gap:7px;padding:6px 10px;border:1px solid #e5e7eb;border-radius:6px;cursor:pointer;font-size:12px;color:#374151;background:#fafafa;user-select:none"
                                            onmouseover="this.style.background='#eff6ff'"
                                            onmouseout="this.style.background='#fafafa'">
                                            <input type="checkbox" class="ctx-feature" value="{{ $key }}"
                                                style="accent-color:#2563eb;width:14px;height:14px">
                                            {{ $label }}
                                        </label>
                                    @endforeach
                                </div>
                            </div>

                        </div>
                    </div>

                    <div style="margin-bottom:14px">
                        <label class="cv-label" for="extra-notes">Notas adicionales (opcional)</label>
                        <textarea id="extra-notes" class="code" rows="3"
                            placeholder="Ej: equipo destino es X465-48P, conservar hostname, VLANs de voz necesitan QoS..."></textarea>
                    </div>

                    <div style="display:flex;gap:8px">
                        <button id="convert-btn" class="btn btn-primary" onclick="doConvert()">
                            <span class="spinner"></span>
                            <span class="btn-label">Convertir a EXOS</span>
                        </button>
                        <button class="btn" onclick="clearAll()">Limpiar</button>
                    </div>
                </div>
            </div>

            {{-- ===== COLUMNA DERECHA: Resultado ===== --}}
            <div>
                <div class="card" id="result-card">
                    <h2 style="font-size:16px;font-weight:600;margin-bottom:1rem">Configuración Extreme EXOS</h2>

                    <textarea id="result-config" class="code" rows="50" readonly
                        placeholder="La configuración convertida aparecerá aquí...&#10;&#10;Presiona 'Convertir a EXOS' para comenzar."></textarea>

                    <div class="notes-panel" id="notes-panel"></div>

                    <div class="result-actions">
                        <button class="btn" onclick="copyResult()">⎘ Copiar</button>
                        <button class="btn" onclick="downloadResult()">↓ Descargar .cfg</button>
                        <span class="provider-info" id="provider-info"></span>
                    </div>
                </div>

                {{-- Acceso rápido al historial de la conversión recién hecha --}}
                <div id="history-link-box"
                    style="display:none;margin-top:10px;padding:10px 14px;background:#eff6ff;border:1px solid #93c5fd;border-radius:8px;font-size:13px">
                    ✓ Conversión guardada —
                    <a id="history-link" href="#" style="color:#1d4ed8;font-weight:600">Ver detalle / editar /
                        aprobar →</a>
                </div>
            </div>

        </div>

        {{-- ===== HISTORIAL ===== --}}
        @if ($recent->isNotEmpty())
            <div class="card" style="margin-top:1.5rem">
                <h2 style="font-size:15px;font-weight:600;margin-bottom:1rem">Conversiones recientes</h2>
                <ul class="history-list">
                    @foreach ($recent as $item)
                        <li>
                            <a href="{{ route('admin.history.show', $item) }}">
                                {{ $item->vendor_label }} → Extreme EXOS
                                <span style="color:var(--muted)">({{ $item->role_label }})</span>
                            </a>
                            <div class="history-meta">
                                {{ $item->created_at->format('d/m/Y H:i') }}
                                &nbsp;·&nbsp; vía {{ $item->provider_used }}
                                &nbsp;·&nbsp; {{ $item->model_used }}
                            </div>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif

    </div>
@endsection

@section('scripts')
    <script>
        // ---- Provider badge ----
        async function checkProvider() {
            try {
                const r = await fetch('{{ route('admin.provider.status') }}');
                const d = await r.json();
                updateBadge(d);
                if (!d.manual) document.getElementById('provider-select').value = 'auto';
            } catch {
                document.getElementById('provider-label').textContent = 'Sin conexión';
            }
        }
        async function setProvider(value) {
            try {
                const r = await fetch('{{ route('admin.provider.set') }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content
                    },
                    body: JSON.stringify({
                        provider: value
                    }),
                });
                const d = await r.json();
                updateBadge(d);
            } catch (err) {
                console.error('Error al cambiar proveedor:', err);
            }
        }

        function updateBadge(d) {
            const badge = document.getElementById('provider-badge');
            const label = document.getElementById('provider-label');
            const manual = d.manual ? ' (manual)' : '';
            if (d.online) {
                badge.className = 'online';
                label.textContent = '☁ API Anthropic' + manual;
            } else {
                badge.className = 'offline';
                label.textContent = '⬡ Ollama local' + manual;
            }
        }
        checkProvider();
        setInterval(checkProvider, 30000);

        // ---- Ejemplo ----
        const EXAMPLE = `! Cisco IOS - Switch de acceso
hostname SW-ACCESO-01
!
vlan 10
 name Usuarios
vlan 20
 name Voz_IP
vlan 99
 name Management
!
spanning-tree mode rapid-pvst
spanning-tree vlan 10,20 priority 32768
!
interface GigabitEthernet0/1
 description Uplink-Core
 switchport mode trunk
 switchport trunk allowed vlan 10,20,99
 switchport trunk native vlan 99
 spanning-tree portfast trunk
!
interface GigabitEthernet0/2
 description PC-Usuario
 switchport mode access
 switchport access vlan 10
 switchport voice vlan 20
 spanning-tree portfast
 spanning-tree bpduguard enable
 no shutdown
!
interface Vlan99
 description Management
 ip address 192.168.99.10 255.255.255.0
 no shutdown
!
ip default-gateway 192.168.99.1
!
snmp-server community public RO
line vty 0 4
 transport input ssh
 login local
!
username admin privilege 15 secret cisco123`;

        function loadExample() {
            document.getElementById('source-config').value = EXAMPLE;
            document.getElementById('vendor').value = 'cisco-ios';
            document.getElementById('role').value = 'access';
        }

        // ---- Depurador ----
        let _originalConfigBeforeClean = null;

        async function doClean() {
            const config = document.getElementById('source-config').value.trim();
            if (!config) {
                alert('Pega una configuración primero.');
                return;
            }
            const btn = document.getElementById('clean-btn');
            const spin = document.getElementById('clean-spinner');
            btn.disabled = true;
            spin.style.display = 'inline-block';
            try {
                const resp = await fetch('{{ route('admin.convert.clean') }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content
                    },
                    body: JSON.stringify({
                        config
                    }),
                });
                const data = await resp.json();
                if (!data.success) {
                    alert('Error al depurar: ' + (data.message ?? ''));
                    return;
                }
                _originalConfigBeforeClean = config;
                document.getElementById('source-config').value = data.config;
                const s = data.summary;
                document.getElementById('clean-report-text').textContent =
                    ` ${s.original_lines} líneas → ${s.cleaned_lines} líneas (−${s.removed_lines} / ${s.removed_pct}% eliminado)`;
                document.getElementById('clean-report').style.display = 'block';
            } catch (err) {
                alert('Error de red: ' + err.message);
            } finally {
                btn.disabled = false;
                spin.style.display = 'none';
            }
        }

        function undoClean() {
            if (_originalConfigBeforeClean !== null) {
                document.getElementById('source-config').value = _originalConfigBeforeClean;
                _originalConfigBeforeClean = null;
                document.getElementById('clean-report').style.display = 'none';
            }
        }

        // ---- Wizard ----
        let _wizardOpen = false;

        function toggleWizard() {
            _wizardOpen = !_wizardOpen;
            document.getElementById('wizard-panel').style.display = _wizardOpen ? 'block' : 'none';
            document.getElementById('wizard-arrow').style.transform = _wizardOpen ? 'rotate(180deg)' : '';
        }

        function onEquipmentTypeChange() {
            const type = document.getElementById('ctx-equipment-type').value;
            document.getElementById('stack-size-row').style.display = type === 'stack' ? 'block' : 'none';
            document.querySelectorAll('.ctx-feature').forEach(cb => {
                if (cb.value === 'stack') cb.checked = (type === 'stack');
            });
        }

        function getContext() {
            const features = Array.from(document.querySelectorAll('.ctx-feature:checked')).map(cb => cb.value);
            const equipmentType = document.getElementById('ctx-equipment-type').value;
            if (equipmentType === 'stack') features.push('stack');
            return {
                equipment_type: equipmentType,
                features: [...new Set(features)],
                stack_size: equipmentType === 'stack' ? parseInt(document.getElementById('ctx-stack-size').value) : null,
                target_version: document.getElementById('ctx-target-version').value || null,
            };
        }

        // ---- Conversión ----
        async function doConvert() {
            const config = document.getElementById('source-config').value.trim();
            if (!config) {
                alert('Pega una configuración primero.');
                return;
            }
            const btn = document.getElementById('convert-btn');
            btn.classList.add('loading');
            btn.disabled = true;
            document.getElementById('result-config').value =
                'Analizando configuración y generando equivalencia EXOS...\nEsto puede tomar 20-60 segundos.';
            document.getElementById('notes-panel').style.display = 'none';
            document.getElementById('history-link-box').style.display = 'none';
            try {
                const resp = await fetch('{{ route('admin.convert') }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content
                    },
                    body: JSON.stringify({
                        config: config,
                        vendor: document.getElementById('vendor').value,
                        role: document.getElementById('role').value,
                        extra_notes: document.getElementById('extra-notes').value,
                        context: getContext(),
                    }),
                });
                const data = await resp.json();
                if (!data.success) {
                    document.getElementById('result-config').value = '# Error: ' + data.message;
                    return;
                }
                document.getElementById('result-config').value = data.result;
                document.getElementById('provider-info').textContent =
                    `${data.provider === 'anthropic' ? '☁ API Anthropic' : '⬡ Ollama local'} — ${data.model}`;
                if (data.notes) {
                    const panel = document.getElementById('notes-panel');
                    panel.textContent = data.notes;
                    panel.style.display = 'block';
                }
                // Mostrar enlace al historial
                if (data.history_id) {
                    const histUrl = `{{ url('/admin/history') }}/${data.history_id}`;
                    document.getElementById('history-link').href = histUrl;
                    document.getElementById('history-link-box').style.display = 'block';
                }
            } catch (err) {
                document.getElementById('result-config').value = '# Error de red: ' + err.message;
            } finally {
                btn.classList.remove('loading');
                btn.disabled = false;
            }
        }

        // ---- Utilidades ----
        function clearAll() {
            document.getElementById('source-config').value = '';
            document.getElementById('extra-notes').value = '';
            document.getElementById('result-config').value = '';
            document.getElementById('notes-panel').style.display = 'none';
            document.getElementById('provider-info').textContent = '';
            document.getElementById('clean-report').style.display = 'none';
            document.getElementById('history-link-box').style.display = 'none';
            _originalConfigBeforeClean = null;
        }

        function copyResult() {
            const text = document.getElementById('result-config').value;
            if (!text) return;
            if (navigator.clipboard && window.isSecureContext) {
                navigator.clipboard.writeText(text).then(showCopyOk).catch(() => fallbackCopy(text));
            } else {
                fallbackCopy(text);
            }
        }

        function fallbackCopy(text) {
            const el = document.getElementById('result-config');
            el.select();
            el.setSelectionRange(0, 99999);
            try {
                document.execCommand('copy');
                showCopyOk();
            } catch {
                alert('Selecciona el texto con Ctrl+A y cópialo manualmente.');
            }
        }

        function showCopyOk() {
            const btn = document.querySelector('[onclick="copyResult()"]');
            if (!btn) return;
            const orig = btn.innerHTML;
            btn.innerHTML = '✓ Copiado';
            btn.disabled = true;
            setTimeout(() => {
                btn.innerHTML = orig;
                btn.disabled = false;
            }, 2000);
        }

        function downloadResult() {
            const text = document.getElementById('result-config').value;
            if (!text || text.startsWith('# Error')) return;
            const a = Object.assign(document.createElement('a'), {
                href: URL.createObjectURL(new Blob([text], {
                    type: 'text/plain'
                })),
                download: 'config-extreme-exos.cfg',
            });
            a.click();
        }
    </script>
@endsection
