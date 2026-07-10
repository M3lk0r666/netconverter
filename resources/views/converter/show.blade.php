@extends('layouts.admin')
@section('title', 'Detalle de conversión')

@push('styles')
    @include('layouts.includes.converter-styles')
@endpush

@section('content')
    <div class="p-4">

        {{-- Breadcrumb --}}
        <div style="display:flex;align-items:center;gap:6px;margin-bottom:16px;font-size:13px">
            <a href="{{ route('admin.history.index') }}" style="color:var(--accent);text-decoration:none">
                ← Historial
            </a>
            <span style="color:#d1d5db">/</span>
            <span style="color:#6b7280">Conversión #{{ $conversion->id }}</span>
        </div>

        <div class="card">

            {{-- ── Encabezado: título + meta ── --}}
            <div style="margin-bottom:14px">
                <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap">
                    <h2 style="font-size:17px;font-weight:700;color:#111827;margin:0">
                        {{ $conversion->vendor_label }} → Extreme EXOS
                    </h2>
                    <span
                        style="font-size:13px;font-weight:500;color:#6b7280;background:#f3f4f6;padding:2px 10px;border-radius:99px">
                        {{ $conversion->role_label }}
                    </span>
                    @if ($conversion->validated)
                        <span
                            style="display:inline-flex;align-items:center;gap:4px;background:#d1fae5;color:#065f46;
                                 font-size:12px;font-weight:600;padding:3px 10px;border-radius:99px">
                            ✓ Aprobada RAG
                        </span>
                    @endif
                </div>
                <p style="font-size:12px;color:#9ca3af;margin-top:5px">
                    {{ $conversion->created_at->format('d/m/Y H:i') }}
                    &nbsp;·&nbsp; {{ $conversion->provider_used }}
                    &nbsp;·&nbsp; {{ $conversion->model_used }}
                </p>
            </div>

            {{-- ── Barra de acciones ── --}}
            <div
                style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;
                    padding:10px 14px;background:#f9fafb;border:1px solid #e5e7eb;
                    border-radius:8px;margin-bottom:16px">

                {{-- Acción principal --}}
                <button class="btn btn-primary" onclick="copyResult()">
                    ⎘ Copiar EXOS
                </button>

                {{-- Editar --}}
                <button id="btn-edit-toggle" onclick="toggleEditMode()"
                    style="display:inline-flex;align-items:center;gap:5px;
                           background:#eff6ff;color:#1d4ed8;border:1px solid #93c5fd;
                           font-size:13px;font-weight:600;padding:6px 14px;border-radius:8px;cursor:pointer">
                    ✏ Editar resultado
                </button>

                {{-- Separador visual --}}
                <span style="width:1px;height:28px;background:#e5e7eb;margin:0 4px"></span>

                {{-- Guardar como referencia --}}
                <button onclick="document.getElementById('modal-save-ref').style.display='flex'"
                    style="display:inline-flex;align-items:center;gap:5px;
                           background:#f0fdf4;color:#15803d;border:1px solid #86efac;
                           font-size:13px;font-weight:600;padding:6px 14px;border-radius:8px;cursor:pointer">
                    ＋ Guardar como Referencia
                </button>

                {{-- Aprobar / Desaprobar RAG --}}
                <button onclick="document.getElementById('modal-validate').style.display='flex'"
                    style="display:inline-flex;align-items:center;gap:5px;font-size:13px;font-weight:600;
                           padding:6px 14px;border-radius:8px;cursor:pointer;
                           background:{{ $conversion->validated ? '#fef3c7' : '#f0fdf4' }};
                           color:{{ $conversion->validated ? '#92400e' : '#166534' }};
                           border:1px solid {{ $conversion->validated ? '#fcd34d' : '#86efac' }}">
                    {{ $conversion->validated ? '✗ Desaprobar RAG' : '✓ Aprobar como referencia RAG' }}
                </button>
            </div>

            {{-- Save-edit toolbar (hidden by default) --}}
            <div id="edit-toolbar"
                style="display:none;background:#fef9c3;border:1px solid #fde047;border-radius:8px;padding:10px 14px;margin-bottom:12px;font-size:13px;color:#713f12;display:none;align-items:center;gap:10px;flex-wrap:wrap">
                <span>✏ Modo edición activo — modifica la configuración EXOS y guarda los cambios.</span>
                <div style="margin-left:auto;display:flex;gap:8px">
                    <button onclick="cancelEditMode()"
                        style="padding:5px 14px;border-radius:6px;border:1px solid #d1d5db;background:#fff;font-size:12px;cursor:pointer">
                        Cancelar
                    </button>
                    <button onclick="saveResult()"
                        style="padding:5px 14px;border-radius:6px;background:#2563eb;color:#fff;font-weight:600;font-size:12px;border:none;cursor:pointer">
                        Guardar cambios
                    </button>
                </div>
            </div>

            {{-- Configuraciones --}}
            <div class="two-col">
                <div>
                    <label style="font-size:13px;color:var(--muted);margin-bottom:6px;display:block">Configuración
                        original</label>
                    <textarea class="code" rows="50" readonly>{{ $conversion->source_config }}</textarea>
                </div>
                <div>
                    <label
                        style="font-size:13px;color:var(--muted);margin-bottom:6px;display:flex;align-items:center;gap:6px">
                        Configuración EXOS generada
                        <span id="edited-badge"
                            style="display:none;background:#dbeafe;color:#1e40af;font-size:10px;font-weight:700;padding:2px 7px;border-radius:20px">
                            EDITADA
                        </span>
                    </label>
                    <textarea id="result-text" class="code" rows="50" readonly>{{ $conversion->result_config }}</textarea>
                </div>
            </div>

            @if ($conversion->notes)
                <div class="notes-panel" style="display:block;margin-top:1rem">
                    <strong style="display:block;margin-bottom:6px;color:var(--warn-txt)">Análisis y notas de conversión</strong>
                    <pre style="white-space:pre-wrap;font-family:inherit;font-size:12.5px;line-height:1.6;margin:0">{{ $conversion->notes }}</pre>
                </div>
            @endif

            @if ($conversion->validation_notes)
                <div
                    style="margin-top:12px;padding:12px 16px;background:#f0fdf4;border:1px solid #bbf7d0;border-radius:8px;font-size:13px;color:#166534">
                    <strong>Notas de validación:</strong> {{ $conversion->validation_notes }}
                </div>
            @endif

            {{-- ── Panel de Auditoría ── --}}
            <div style="margin-top:20px;border:1px solid #e5e7eb;border-radius:10px;overflow:hidden" id="audit-panel">

                {{-- Cabecera ── --}}
                <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:10px;
                            padding:12px 18px;background:#f9fafb;border-bottom:1px solid #e5e7eb">
                    <div style="display:flex;align-items:center;gap:10px">
                        <span style="font-size:14px;font-weight:700;color:#111827">
                            🔍 Reporte de Auditoría
                        </span>
                        @if($conversion->audited_at)
                            @php
                                $report    = $conversion->audit_report ?? [];
                                $riskLevel = $report['risk_level'] ?? null;
                                $equivPct  = $report['equivalence_percent'] ?? null;
                                $riskColor = match($riskLevel) {
                                    'low'      => ['bg'=>'#d1fae5','txt'=>'#065f46','label'=>'✓ Bajo riesgo'],
                                    'medium'   => ['bg'=>'#fef3c7','txt'=>'#92400e','label'=>'⚠ Riesgo medio'],
                                    'high','critical' => ['bg'=>'#fee2e2','txt'=>'#b91c1c','label'=>'✗ Riesgo alto'],
                                    default    => ['bg'=>'#f3f4f6','txt'=>'#6b7280','label'=>'—'],
                                };
                            @endphp
                            <span style="background:{{ $riskColor['bg'] }};color:{{ $riskColor['txt'] }};
                                         font-size:12px;font-weight:700;padding:3px 10px;border-radius:99px">
                                {{ $riskColor['label'] }}
                            </span>
                            @if($equivPct !== null)
                            <span style="font-size:13px;font-weight:800;color:#111827">{{ $equivPct }}%</span>
                            <span style="font-size:12px;color:#6b7280">equivalencia funcional</span>
                            @endif
                        @else
                            <span style="font-size:12px;color:#9ca3af">Sin auditoría aún</span>
                        @endif
                    </div>
                    <div style="display:flex;align-items:center;gap:8px">
                        @if($conversion->audited_at)
                            <span style="font-size:11px;color:#9ca3af">
                                Última auditoría: {{ $conversion->audited_at->format('d/m/Y H:i') }}
                            </span>
                        @endif
                        <button id="btn-reaudit" onclick="runReAudit()"
                                style="display:inline-flex;align-items:center;gap:5px;
                                       padding:6px 14px;border-radius:7px;font-size:12px;font-weight:600;cursor:pointer;
                                       background:#eff6ff;color:#1d4ed8;border:1px solid #93c5fd">
                            ↺ {{ $conversion->audited_at ? 'Re-auditar' : 'Ejecutar auditoría' }}
                        </button>
                    </div>
                </div>

                {{-- Cuerpo — resultados ── --}}
                <div id="audit-body" style="padding:16px 18px">

                    @if($conversion->audit_report)
                    @php
                        $report    = $conversion->audit_report;
                        $summary   = $report['summary']        ?? [];
                        $catScores = $report['category_scores'] ?? [];
                        $findings  = $report['findings']       ?? [];
                        $criticals = array_filter($findings, fn($f) => $f['severity'] === 'critical');
                        $warnings  = array_filter($findings, fn($f) => $f['severity'] === 'warning');
                        $oks       = array_filter($findings, fn($f) => $f['severity'] === 'ok');

                        $scoreColors = fn(int $s) => match(true) {
                            $s >= 90 => '#16a34a',
                            $s >= 60 => '#d97706',
                            default  => '#dc2626',
                        };
                    @endphp

                    {{-- Scores por categoría ── --}}
                    @if(!empty($catScores))
                    <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(130px,1fr));gap:10px;margin-bottom:18px">
                        @foreach($catScores as $cat => $score)
                        <div style="background:#f9fafb;border:1px solid #e5e7eb;border-radius:8px;padding:10px;text-align:center">
                            <div style="font-size:22px;font-weight:800;color:{{ $scoreColors($score) }}">{{ $score }}%</div>
                            <div style="font-size:11px;font-weight:600;color:#6b7280;text-transform:uppercase;letter-spacing:.04em;margin-top:2px">
                                {{ $cat }}
                            </div>
                        </div>
                        @endforeach
                    </div>
                    @endif

                    {{-- Críticos ── --}}
                    @foreach($criticals as $f)
                    <div style="display:flex;gap:10px;padding:10px 14px;background:#fef2f2;border-left:3px solid #ef4444;
                                border-radius:0 6px 6px 0;margin-bottom:8px;font-size:13px">
                        <span style="color:#dc2626;font-weight:700;flex-shrink:0">✗</span>
                        <div>
                            <div style="font-weight:700;color:#b91c1c">{{ $f['title'] }}</div>
                            <div style="color:#374151;margin-top:2px">{{ $f['description'] }}</div>
                            @if(!empty($f['recommendation']))
                            <div style="color:#6b7280;margin-top:3px;font-size:12px">
                                → {{ $f['recommendation'] }}
                            </div>
                            @endif
                        </div>
                    </div>
                    @endforeach

                    {{-- Warnings ── --}}
                    @foreach($warnings as $f)
                    <div style="display:flex;gap:10px;padding:10px 14px;background:#fef9c3;border-left:3px solid #f59e0b;
                                border-radius:0 6px 6px 0;margin-bottom:8px;font-size:13px">
                        <span style="color:#d97706;font-weight:700;flex-shrink:0">⚠</span>
                        <div>
                            <div style="font-weight:700;color:#92400e">{{ $f['title'] }}</div>
                            <div style="color:#374151;margin-top:2px">{{ $f['description'] }}</div>
                            @if(!empty($f['recommendation']))
                            <div style="color:#6b7280;margin-top:3px;font-size:12px">
                                → {{ $f['recommendation'] }}
                            </div>
                            @endif
                        </div>
                    </div>
                    @endforeach

                    {{-- OKs (colapsados) ── --}}
                    @if(!empty($oks))
                    <details style="margin-top:4px">
                        <summary style="cursor:pointer;font-size:12px;color:#16a34a;font-weight:600;padding:6px 0;
                                        list-style:none;display:flex;align-items:center;gap:6px">
                            <span>✓ {{ count($oks) }} verificaciones correctas</span>
                        </summary>
                        <div style="margin-top:6px;display:flex;flex-direction:column;gap:4px">
                        @foreach($oks as $f)
                        <div style="display:flex;gap:8px;padding:7px 12px;background:#f0fdf4;border-radius:6px;font-size:12px">
                            <span style="color:#16a34a;flex-shrink:0">✓</span>
                            <span style="color:#374151">{{ $f['title'] }}</span>
                        </div>
                        @endforeach
                        </div>
                    </details>
                    @endif

                    @else
                    <p style="text-align:center;color:#9ca3af;font-size:13px;padding:24px 0">
                        Sin reporte de auditoría. Haz clic en "Ejecutar auditoría" para analizar esta conversión.
                    </p>
                    @endif

                </div>{{-- /audit-body --}}
            </div>{{-- /audit-panel --}}

        </div>

        {{-- ============================================================
         Modal: Guardar como Referencia RAG
    ============================================================ --}}
        <div id="modal-save-ref"
            style="display:none;position:fixed;inset:0;background:rgba(0,0,0,0.5);z-index:1000;align-items:center;justify-content:center">
            <div
                style="background:#fff;border-radius:12px;padding:28px;width:520px;max-width:95vw;max-height:90vh;overflow-y:auto">
                <h3 style="font-size:16px;font-weight:700;margin-bottom:4px">Guardar como Referencia RAG</h3>
                <p style="font-size:13px;color:#6b7280;margin-bottom:20px">
                    Esta conversión (editada si la modificaste) se guardará en la Biblioteca de Referencias
                    y el modelo la usará como guía en futuras conversiones similares.
                </p>

                <form id="form-save-ref" method="POST" action="{{ route('admin.reference.store') }}">
                    @csrf

                    {{-- Campos ocultos con la config --}}
                    <input type="hidden" name="source_config" value="{{ $conversion->source_config }}">
                    {{-- target_config se actualiza via JS con el valor actual del textarea --}}
                    <input type="hidden" id="ref-target-config" name="target_config"
                        value="{{ $conversion->result_config }}">

                    <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-bottom:14px">
                        <div>
                            <label style="display:block;font-size:13px;font-weight:500;color:#374151;margin-bottom:4px">
                                Nombre descriptivo *
                            </label>
                            <input type="text" name="name"
                                value="{{ Str::upper($conversion->vendor) }}-{{ Str::upper($conversion->role) }}-{{ $conversion->created_at->format('Ymd') }}"
                                style="width:100%;border:1px solid #d1d5db;border-radius:8px;padding:8px 10px;font-size:13px">
                        </div>
                        <div>
                            <label style="display:block;font-size:13px;font-weight:500;color:#374151;margin-bottom:4px">
                                Fabricante origen *
                            </label>
                            <select name="vendor"
                                style="width:100%;border:1px solid #d1d5db;border-radius:8px;padding:8px 10px;font-size:13px">
                                <option value="cisco-ios" {{ $conversion->vendor === 'cisco-ios' ? 'selected' : '' }}>
                                    Cisco IOS / IOS-XE</option>
                                <option value="cisco-nxos" {{ $conversion->vendor === 'cisco-nxos' ? 'selected' : '' }}>
                                    Cisco NX-OS</option>
                                <option value="huawei-vrp" {{ $conversion->vendor === 'huawei-vrp' ? 'selected' : '' }}>
                                    Huawei VRP</option>
                                <option value="extreme-exos"
                                    {{ $conversion->vendor === 'extreme-exos' ? 'selected' : '' }}>Extreme EXOS</option>
                                <option value="aruba-oscx" {{ $conversion->vendor === 'aruba-oscx' ? 'selected' : '' }}>
                                    Aruba OS-CX</option>
                            </select>
                        </div>
                        <div>
                            <label style="display:block;font-size:13px;font-weight:500;color:#374151;margin-bottom:4px">
                                Rol del equipo *
                            </label>
                            <select name="role"
                                style="width:100%;border:1px solid #d1d5db;border-radius:8px;padding:8px 10px;font-size:13px">
                                <option value="access" {{ $conversion->role === 'access' ? 'selected' : '' }}>
                                    Acceso</option>
                                <option value="distribution"
                                    {{ $conversion->role === 'distribution' ? 'selected' : '' }}>Distribución</option>
                                <option value="core" {{ $conversion->role === 'core' ? 'selected' : '' }}>Core
                                </option>
                                <option value="stack" {{ $conversion->role === 'stack' ? 'selected' : '' }}>Stack
                                    de acceso</option>
                                <option value="collapsed-core"
                                    {{ $conversion->role === 'collapsed-core' ? 'selected' : '' }}>Core colapsado</option>
                            </select>
                        </div>
                        <div>
                            <label style="display:block;font-size:13px;font-weight:500;color:#374151;margin-bottom:4px">
                                Tipo de equipo
                            </label>
                            <select name="equipment_type"
                                style="width:100%;border:1px solid #d1d5db;border-radius:8px;padding:8px 10px;font-size:13px">
                                <option value="standalone">Standalone</option>
                                <option value="stack">Stack</option>
                                <option value="distribution">Distribución</option>
                                <option value="core">Core</option>
                                <option value="border">Border</option>
                            </select>
                        </div>
                    </div>

                    {{-- Tags --}}
                    <div style="margin-bottom:14px">
                        <label style="display:block;font-size:13px;font-weight:500;color:#374151;margin-bottom:6px">
                            Tags de features <span style="font-weight:400;color:#9ca3af">(marca las que aplican)</span>
                        </label>
                        <div style="display:flex;flex-wrap:wrap;gap:6px">
                            @foreach (\App\Services\ExosCommandDictionary::availableFeatures() as $key => $lbl)
                                <label
                                    style="display:inline-flex;align-items:center;gap:5px;padding:4px 10px;border-radius:20px;border:1px solid #e5e7eb;background:#f9fafb;font-size:12px;cursor:pointer">
                                    <input type="checkbox" name="tags[]" value="{{ $key }}"
                                        style="width:12px;height:12px;accent-color:#2563eb">
                                    {{ $lbl }}
                                </label>
                            @endforeach
                        </div>
                    </div>

                    {{-- Notas --}}
                    <div style="margin-bottom:20px">
                        <label style="display:block;font-size:13px;font-weight:500;color:#374151;margin-bottom:4px">
                            Notas del ingeniero <span style="font-weight:400;color:#9ca3af">(opcional)</span>
                        </label>
                        <textarea name="notes" rows="3" placeholder="Qué revisaste, qué ajustaste, particularidades..."
                            style="width:100%;border:1px solid #d1d5db;border-radius:8px;padding:8px 10px;font-size:13px;resize:vertical"></textarea>
                    </div>

                    <div style="display:flex;gap:8px;justify-content:flex-end">
                        <button type="button" onclick="document.getElementById('modal-save-ref').style.display='none'"
                            style="padding:8px 16px;border-radius:8px;border:1px solid #d1d5db;background:#fff;font-size:13px;cursor:pointer">
                            Cancelar
                        </button>
                        <button type="submit" id="btn-save-ref"
                            style="padding:8px 20px;border-radius:8px;background:#16a34a;color:#fff;font-size:13px;font-weight:600;border:none;cursor:pointer">
                            Guardar Referencia
                        </button>
                    </div>
                </form>
            </div>
        </div>

        {{-- Modal: aprobar / desaprobar --}}
        <div id="modal-validate"
            style="display:none;position:fixed;inset:0;background:rgba(0,0,0,0.5);z-index:1000;align-items:center;justify-content:center">
            <div style="background:#fff;border-radius:12px;padding:28px;width:460px;max-width:95vw">
                <h3 style="font-size:16px;font-weight:700;margin-bottom:8px">
                    {{ $conversion->validated ? 'Desaprobar conversión' : 'Aprobar como referencia RAG' }}
                </h3>
                <p style="font-size:13px;color:#6b7280;margin-bottom:16px">
                    @if ($conversion->validated)
                        Esta conversión dejará de usarse como ejemplo en futuras conversiones del mismo fabricante y rol.
                    @else
                        Esta conversión se añadirá al contexto RAG y el modelo la usará como guía en futuras conversiones
                        de <strong>{{ $conversion->vendor_label }}</strong> —
                        <strong>{{ $conversion->role_label }}</strong>.
                    @endif
                </p>
                <form method="POST" action="{{ route('admin.conversions.toggle-validation', $conversion) }}">
                    @csrf @method('PATCH')
                    <textarea name="validation_notes" rows="3"
                        placeholder="Notas de validación (opcional): qué revisaste, qué ajustaste..."
                        style="width:100%;border:1px solid #d1d5db;border-radius:8px;padding:10px;font-size:13px;margin-bottom:16px;resize:vertical">{{ $conversion->validation_notes }}</textarea>
                    <div style="display:flex;gap:8px;justify-content:flex-end">
                        <button type="button" onclick="document.getElementById('modal-validate').style.display='none'"
                            style="padding:8px 16px;border-radius:8px;border:1px solid #d1d5db;background:#fff;font-size:13px;cursor:pointer">
                            Cancelar
                        </button>
                        <button type="submit"
                            style="padding:8px 20px;border-radius:8px;background:{{ $conversion->validated ? '#ef4444' : '#2563eb' }};color:#fff;font-size:13px;font-weight:600;border:none;cursor:pointer">
                            {{ $conversion->validated ? 'Desaprobar' : 'Aprobar referencia' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>{{-- /p-4 --}}
@endsection

@section('scripts')
    <script>
        const UPDATE_URL = "{{ route('admin.conversions.update-result', $conversion) }}";
        const CSRF_TOKEN = document.querySelector('meta[name="csrf-token"]').content;
        let editMode = false;
        let originalVal = null;

        // ---- Copiar ----
        function copyResult() {
            const text = document.getElementById('result-text').value;
            if (!text) return;
            if (navigator.clipboard && window.isSecureContext) {
                navigator.clipboard.writeText(text).then(showCopyOk).catch(() => fallbackCopy(text));
            } else {
                fallbackCopy(text);
            }
        }

        function fallbackCopy(text) {
            const el = document.getElementById('result-text');
            const wasRO = el.readOnly;
            el.readOnly = false;
            el.select();
            el.setSelectionRange(0, 99999);
            try {
                document.execCommand('copy');
                showCopyOk();
            } catch {
                alert('Selecciona el texto con Ctrl+A y cópialo manualmente.');
            }
            el.readOnly = wasRO;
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

        // ---- Edición ----
        function toggleEditMode() {
            const ta = document.getElementById('result-text');
            const toolbar = document.getElementById('edit-toolbar');
            const btn = document.getElementById('btn-edit-toggle');
            editMode = !editMode;

            if (editMode) {
                originalVal = ta.value;
                ta.readOnly = false;
                ta.style.border = '2px solid #3b82f6';
                ta.style.background = '#eff6ff';
                toolbar.style.display = 'flex';
                btn.textContent = '✕ Cancelar edición';
                ta.focus();
            } else {
                cancelEditMode();
            }
        }

        function cancelEditMode() {
            const ta = document.getElementById('result-text');
            if (originalVal !== null) ta.value = originalVal;
            exitEditUI();
        }

        function exitEditUI() {
            const ta = document.getElementById('result-text');
            const toolbar = document.getElementById('edit-toolbar');
            const btn = document.getElementById('btn-edit-toggle');
            editMode = false;
            ta.readOnly = true;
            ta.style.border = '';
            ta.style.background = '';
            toolbar.style.display = 'none';
            btn.textContent = '✏ Editar resultado';
        }

        async function saveResult() {
            const ta = document.getElementById('result-text');
            const text = ta.value;
            try {
                const r = await fetch(UPDATE_URL, {
                    method: 'PATCH',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': CSRF_TOKEN
                    },
                    body: JSON.stringify({
                        result_config: text
                    }),
                });
                const json = await r.json();
                if (json.success) {
                    document.getElementById('edited-badge').style.display = 'inline';
                    originalVal = text; // nueva línea base
                    exitEditUI();
                    // Actualizar también el campo oculto del modal
                    document.getElementById('ref-target-config').value = text;
                } else {
                    alert('Error al guardar: ' + (json.message || 'desconocido'));
                }
            } catch (e) {
                alert('Error de red: ' + e.message);
            }
        }

        // ---- Modal guardar como referencia ----
        // Sincronizar el campo oculto con el textarea justo antes de abrir el modal
        document.querySelector('[onclick*="modal-save-ref"]')?.addEventListener('click', function() {
            document.getElementById('ref-target-config').value =
                document.getElementById('result-text').value;
        });

        // ---- Re-auditar ----
        const REAUDIT_URL = "{{ route('admin.conversions.re-audit', $conversion) }}";

        async function runReAudit() {
            const btn = document.getElementById('btn-reaudit');
            btn.disabled = true;
            btn.textContent = '⏳ Auditando…';

            try {
                const r = await fetch(REAUDIT_URL, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': CSRF_TOKEN },
                });
                const json = await r.json();
                if (json.success) {
                    // Recargar la página para mostrar el nuevo reporte
                    window.location.reload();
                } else {
                    alert('Error en auditoría: ' + (json.message || 'desconocido'));
                    btn.disabled = false;
                    btn.textContent = '↺ Re-auditar';
                }
            } catch (e) {
                alert('Error de red: ' + e.message);
                btn.disabled = false;
                btn.textContent = '↺ Re-auditar';
            }
        }
    </script>
@endsection
