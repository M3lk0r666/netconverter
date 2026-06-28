@extends('layouts.admin')
@section('title', 'Configuración Generada — ' . $generatedConfig->sysname)

@push('styles')
    @include('layouts.includes.converter-styles')
@endpush

@section('content')
<div class="p-4">

    {{-- Breadcrumb ── --}}
    <div style="display:flex;align-items:center;gap:6px;margin-bottom:16px;font-size:13px">
        <a href="{{ route('admin.config-builder.index') }}" style="color:var(--accent);text-decoration:none">
            ← Configuraciones Generadas
        </a>
        <span style="color:#d1d5db">/</span>
        <span style="color:#6b7280">{{ $generatedConfig->name }}</span>
    </div>

    <div class="card">

        {{-- Encabezado ── --}}
        <div style="margin-bottom:14px">
            <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap">
                <h2 style="font-size:17px;font-weight:700;color:#111827;margin:0">
                    {{ $generatedConfig->name }}
                </h2>
                <span style="font-size:12px;font-weight:600;background:#eff6ff;color:#1d4ed8;padding:2px 10px;border-radius:99px">
                    Extreme EXOS
                </span>
                <span style="font-size:12px;color:#6b7280;background:#f3f4f6;padding:2px 10px;border-radius:99px">
                    {{ $generatedConfig->vlan_count }} VLANs
                </span>
                @if($generatedConfig->validated)
                <span style="display:inline-flex;align-items:center;gap:4px;background:#d1fae5;color:#065f46;
                             font-size:12px;font-weight:600;padding:3px 10px;border-radius:99px">
                    ✓ Aprobada RAG
                </span>
                @endif
            </div>
            <p style="font-size:12px;color:#9ca3af;margin-top:5px">
                {{ $generatedConfig->created_at->format('d/m/Y H:i') }}
                &nbsp;·&nbsp; {{ $generatedConfig->provider_used }}
                &nbsp;·&nbsp; {{ $generatedConfig->model_used }}
                &nbsp;·&nbsp; SysName: <strong style="color:#374151">{{ $generatedConfig->sysname }}</strong>
            </p>
        </div>

        {{-- Barra de acciones ── --}}
        <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;
                    padding:10px 14px;background:#f9fafb;border:1px solid #e5e7eb;
                    border-radius:8px;margin-bottom:14px">

            <button onclick="copyResult()"
                style="display:inline-flex;align-items:center;gap:5px;padding:6px 14px;
                       border-radius:7px;background:#eff6ff;color:#1d4ed8;border:1px solid #93c5fd;
                       font-size:12px;font-weight:600;cursor:pointer">
                📋 Copiar EXOS
            </button>
            <button onclick="toggleEditMode()"
                style="display:inline-flex;align-items:center;gap:5px;padding:6px 14px;
                       border-radius:7px;background:#f3f4f6;color:#374151;border:1px solid #d1d5db;
                       font-size:12px;font-weight:600;cursor:pointer">
                ✏ Editar resultado
            </button>

            <span style="width:1px;height:22px;background:#e5e7eb;margin:0 2px"></span>

            <button onclick="document.getElementById('modal-save-ref').style.display='flex'"
                style="display:inline-flex;align-items:center;gap:5px;padding:6px 14px;
                       border-radius:7px;background:#fef3c7;color:#92400e;border:1px solid #fde68a;
                       font-size:12px;font-weight:600;cursor:pointer">
                💾 Guardar como Referencia
            </button>

            <form method="POST" action="{{ route('admin.config-builder.validate', $generatedConfig) }}" style="margin:0">
                @csrf @method('PATCH')
                <button type="submit"
                    style="display:inline-flex;align-items:center;gap:5px;padding:6px 14px;
                           border-radius:7px;font-size:12px;font-weight:600;cursor:pointer;border:1px solid;
                           {{ $generatedConfig->validated
                               ? 'background:#fee2e2;color:#b91c1c;border-color:#fca5a5'
                               : 'background:#d1fae5;color:#065f46;border-color:#6ee7b7' }}">
                    {{ $generatedConfig->validated ? '✗ Desaprobar RAG' : '✓ Aprobar como RAG' }}
                </button>
            </form>
        </div>

        {{-- Toolbar de edición (oculto por defecto) ── --}}
        <div id="edit-toolbar"
            style="display:none;background:#fef9c3;border:1px solid #fde047;border-radius:8px;
                   padding:10px 14px;margin-bottom:12px;font-size:13px;color:#713f12;
                   align-items:center;gap:10px;flex-wrap:wrap">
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

        {{-- Paneles: resumen de datos + config generada ── --}}
        <div class="two-col">

            {{-- Resumen del formulario ── --}}
            <div>
                <label style="font-size:13px;color:var(--muted);margin-bottom:6px;display:block">
                    Parámetros del formulario
                </label>
                @php
                    $fd      = $generatedConfig->form_data;
                    $system  = $fd['system']   ?? [];
                    $vlans   = $fd['vlans']    ?? [];
                    $assigns = $fd['port_assignments'] ?? [];
                    $routing = $fd['routing']  ?? [];
                    $sec     = $fd['security'] ?? [];
                    $svc     = $fd['services'] ?? [];
                    $users   = $fd['users']    ?? [];
                    $stp     = $fd['stp']      ?? [];
                    $snmp    = $fd['snmp']     ?? [];
                @endphp
                <div style="background:#f9fafb;border:1px solid #e5e7eb;border-radius:8px;padding:14px;font-size:12px;line-height:1.8;overflow-y:auto;max-height:700px">

                    <div style="font-weight:700;color:#374151;margin-bottom:6px;font-size:13px">Sistema</div>
                    <table style="width:100%;border-collapse:collapse">
                        @foreach([
                            'Hostname'   => $system['sysname']     ?? '—',
                            'Ubicación'  => $system['syslocation'] ?? '—',
                            'Serie'      => $system['serial']      ?? '—',
                            'Puertos'    => ($system['port_count'] ?? '—') . ' · ' . ($system['mode'] ?? 'standalone'),
                        ] as $k => $v)
                        <tr>
                            <td style="color:#6b7280;padding:2px 8px 2px 0;white-space:nowrap">{{ $k }}</td>
                            <td style="color:#111827;font-weight:600">{{ $v }}</td>
                        </tr>
                        @endforeach
                    </table>

                    @if(!empty($vlans))
                    <div style="font-weight:700;color:#374151;margin:12px 0 4px;font-size:13px">VLANs ({{ count($vlans) }})</div>
                    @foreach($vlans as $v)
                    <div style="display:flex;gap:8px;padding:3px 0;border-bottom:1px solid #f3f4f6">
                        <span style="background:#dbeafe;color:#1e40af;font-size:10px;font-weight:700;padding:1px 6px;border-radius:99px">{{ $v['tag'] ?? '—' }}</span>
                        <span style="color:#111827;font-weight:600">{{ $v['name'] ?? '—' }}</span>
                        @if(!empty($v['ip']))<span style="color:#6b7280">{{ $v['ip'] }}/{{ $v['mask'] ?? '' }}</span>@endif
                        @if(!empty($v['ipforwarding']))<span style="color:#16a34a;font-size:10px;font-weight:700">IP FWD</span>@endif
                    </div>
                    @endforeach
                    @endif

                    @if(!empty($assigns))
                    <div style="font-weight:700;color:#374151;margin:12px 0 4px;font-size:13px">Asignaciones de Puerto</div>
                    @foreach($assigns as $a)
                    <div style="padding:2px 0;color:#374151">
                        <span style="color:#6b7280">{{ $a['vlan'] ?? '—' }}</span>
                        → <code style="background:#f3f4f6;padding:1px 4px;border-radius:3px">{{ $a['ports'] ?? '—' }}</code>
                        <span style="color:{{ ($a['mode'] ?? '') === 'tagged' ? '#1d4ed8' : '#065f46' }};font-size:10px;font-weight:700">{{ strtoupper($a['mode'] ?? '') }}</span>
                    </div>
                    @endforeach
                    @endif

                    @if(!empty($routing['default_gateway']))
                    <div style="font-weight:700;color:#374151;margin:12px 0 4px;font-size:13px">Routing</div>
                    <div style="color:#374151">Default GW: <strong>{{ $routing['default_gateway'] }}</strong></div>
                    @endif

                    @if(!empty($users))
                    <div style="font-weight:700;color:#374151;margin:12px 0 4px;font-size:13px">Usuarios</div>
                    @foreach($users as $u)
                    <div style="color:#374151">{{ $u['username'] ?? '—' }} <span style="color:#6b7280">({{ $u['role'] ?? 'user' }})</span></div>
                    @endforeach
                    @endif

                    <div style="font-weight:700;color:#374151;margin:12px 0 4px;font-size:13px">Seguridad</div>
                    <div style="color:#374151">
                        SSH2: <span style="color:{{ !empty($sec['ssh2']) ? '#16a34a' : '#dc2626' }};font-weight:600">{{ !empty($sec['ssh2']) ? 'Habilitado' : 'No' }}</span>
                        &nbsp;·&nbsp;
                        Telnet: <span style="color:{{ empty($sec['telnet']) ? '#16a34a' : '#dc2626' }};font-weight:600">{{ empty($sec['telnet']) ? 'Deshabilitado' : 'Habilitado' }}</span>
                    </div>

                    @if(!empty($svc['syslog_server']) || !empty($svc['ntp_primary']))
                    <div style="font-weight:700;color:#374151;margin:12px 0 4px;font-size:13px">Servicios</div>
                    @if(!empty($svc['syslog_server']))<div style="color:#374151">Syslog: {{ $svc['syslog_server'] }}</div>@endif
                    @if(!empty($svc['ntp_primary']))<div style="color:#374151">NTP: {{ $svc['ntp_primary'] }}</div>@endif
                    @endif

                    @if(!empty($snmp['enabled']))
                    <div style="font-weight:700;color:#374151;margin:12px 0 4px;font-size:13px">SNMP v3</div>
                    <div style="color:#374151">Usuario: {{ $snmp['username'] ?? '—' }}  Grupo: {{ $snmp['group'] ?? '—' }}</div>
                    @endif
                </div>
            </div>

            {{-- Config EXOS generada ── --}}
            <div>
                <label style="font-size:13px;color:var(--muted);margin-bottom:6px;display:flex;align-items:center;gap:6px">
                    Configuración EXOS generada
                    <span id="edited-badge"
                        style="display:none;background:#dbeafe;color:#1e40af;font-size:10px;font-weight:700;padding:2px 7px;border-radius:20px">
                        EDITADA
                    </span>
                </label>
                <textarea id="result-text" class="code" rows="50" readonly>{{ $generatedConfig->result_config }}</textarea>
            </div>
        </div>

        {{-- Notas ── --}}
        @if($generatedConfig->notes)
        <div class="notes-panel" style="display:block;margin-top:1rem">
            <strong style="display:block;margin-bottom:6px;color:var(--warn-txt)">Notas de generación</strong>
            {{ $generatedConfig->notes }}
        </div>
        @endif

        @if($generatedConfig->validation_notes)
        <div style="margin-top:12px;padding:12px 16px;background:#f0fdf4;border:1px solid #bbf7d0;border-radius:8px;font-size:13px;color:#166534">
            <strong>Notas de validación:</strong> {{ $generatedConfig->validation_notes }}
        </div>
        @endif

        {{-- Panel de Auditoría ── --}}
        <div style="margin-top:20px;border:1px solid #e5e7eb;border-radius:10px;overflow:hidden" id="audit-panel">
            <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:10px;
                        padding:12px 18px;background:#f9fafb;border-bottom:1px solid #e5e7eb">
                <div style="display:flex;align-items:center;gap:10px">
                    <span style="font-size:14px;font-weight:700;color:#111827">🔍 Reporte de Auditoría</span>
                    @if($generatedConfig->audited_at)
                    @php
                        $report    = $generatedConfig->audit_report ?? [];
                        $riskLevel = $report['risk_level'] ?? null;
                        $equivPct  = $report['equivalence_percent'] ?? null;
                        $riskColor = match($riskLevel) {
                            'low'    => ['bg'=>'#d1fae5','txt'=>'#065f46','label'=>'✓ Bajo riesgo'],
                            'medium' => ['bg'=>'#fef3c7','txt'=>'#92400e','label'=>'⚠ Riesgo medio'],
                            'high','critical' => ['bg'=>'#fee2e2','txt'=>'#b91c1c','label'=>'✗ Riesgo alto'],
                            default  => ['bg'=>'#f3f4f6','txt'=>'#6b7280','label'=>'—'],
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
                    <span style="font-size:12px;color:#9ca3af">Sin auditoría</span>
                    @endif
                </div>
                <div style="display:flex;align-items:center;gap:8px">
                    @if($generatedConfig->audited_at)
                    <span style="font-size:11px;color:#9ca3af">{{ $generatedConfig->audited_at->format('d/m/Y H:i') }}</span>
                    @endif
                    <button id="btn-reaudit" onclick="runReAudit()"
                            style="display:inline-flex;align-items:center;gap:5px;padding:6px 14px;
                                   border-radius:7px;font-size:12px;font-weight:600;cursor:pointer;
                                   background:#eff6ff;color:#1d4ed8;border:1px solid #93c5fd">
                        ↺ {{ $generatedConfig->audited_at ? 'Re-auditar' : 'Ejecutar auditoría' }}
                    </button>
                </div>
            </div>

            <div id="audit-body" style="padding:16px 18px">
                @if($generatedConfig->audit_report)
                @php
                    $report    = $generatedConfig->audit_report;
                    $catScores = $report['category_scores'] ?? [];
                    $findings  = $report['findings']        ?? [];
                    $criticals = array_filter($findings, fn($f) => $f['severity'] === 'critical');
                    $warnings  = array_filter($findings, fn($f) => $f['severity'] === 'warning');
                    $oks       = array_filter($findings, fn($f) => $f['severity'] === 'ok');
                    $scoreColor = fn(int $s) => match(true) { $s>=90=>'#16a34a',$s>=60=>'#d97706',default=>'#dc2626' };
                @endphp

                @if(!empty($catScores))
                <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(130px,1fr));gap:10px;margin-bottom:18px">
                    @foreach($catScores as $cat => $score)
                    <div style="background:#f9fafb;border:1px solid #e5e7eb;border-radius:8px;padding:10px;text-align:center">
                        <div style="font-size:22px;font-weight:800;color:{{ $scoreColor($score) }}">{{ $score }}%</div>
                        <div style="font-size:11px;font-weight:600;color:#6b7280;text-transform:uppercase;letter-spacing:.04em;margin-top:2px">{{ $cat }}</div>
                    </div>
                    @endforeach
                </div>
                @endif

                @foreach($criticals as $f)
                <div style="display:flex;gap:10px;padding:10px 14px;background:#fef2f2;border-left:3px solid #ef4444;border-radius:0 6px 6px 0;margin-bottom:8px;font-size:13px">
                    <span style="color:#dc2626;font-weight:700;flex-shrink:0">✗</span>
                    <div>
                        <div style="font-weight:700;color:#b91c1c">{{ $f['title'] }}</div>
                        <div style="color:#374151;margin-top:2px">{{ $f['description'] }}</div>
                        @if(!empty($f['recommendation']))<div style="color:#6b7280;margin-top:3px;font-size:12px">→ {{ $f['recommendation'] }}</div>@endif
                    </div>
                </div>
                @endforeach

                @foreach($warnings as $f)
                <div style="display:flex;gap:10px;padding:10px 14px;background:#fef9c3;border-left:3px solid #f59e0b;border-radius:0 6px 6px 0;margin-bottom:8px;font-size:13px">
                    <span style="color:#d97706;font-weight:700;flex-shrink:0">⚠</span>
                    <div>
                        <div style="font-weight:700;color:#92400e">{{ $f['title'] }}</div>
                        <div style="color:#374151;margin-top:2px">{{ $f['description'] }}</div>
                        @if(!empty($f['recommendation']))<div style="color:#6b7280;margin-top:3px;font-size:12px">→ {{ $f['recommendation'] }}</div>@endif
                    </div>
                </div>
                @endforeach

                @if(!empty($oks))
                <details style="margin-top:4px">
                    <summary style="cursor:pointer;font-size:12px;color:#16a34a;font-weight:600;padding:6px 0;list-style:none">
                        ✓ {{ count($oks) }} verificaciones correctas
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
                    Sin reporte de auditoría. Haz clic en "Ejecutar auditoría" para validar esta configuración.
                </p>
                @endif
            </div>
        </div>

    </div>{{-- /card --}}
</div>

{{-- Modal: Guardar como Referencia ── --}}
<div id="modal-save-ref"
    style="display:none;position:fixed;inset:0;background:rgba(0,0,0,0.5);z-index:1000;align-items:center;justify-content:center">
    <div style="background:#fff;border-radius:12px;padding:28px;width:520px;max-width:95vw;max-height:90vh;overflow-y:auto">
        <h3 style="font-size:16px;font-weight:700;margin-bottom:4px">Guardar como Referencia RAG</h3>
        <p style="font-size:13px;color:#6b7280;margin-bottom:20px">
            Esta configuración generada se guardará en la Biblioteca de Referencias para uso en futuras generaciones.
        </p>
        <form method="POST" action="{{ route('admin.config-builder.save-reference', $generatedConfig) }}">
            @csrf
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-bottom:14px">
                <div>
                    <label style="display:block;font-size:13px;font-weight:500;color:#374151;margin-bottom:4px">Nombre *</label>
                    <input type="text" name="name"
                        value="EXOS-{{ strtoupper($generatedConfig->form_data['system']['sysname'] ?? '') }}-{{ $generatedConfig->created_at->format('Ymd') }}"
                        style="width:100%;border:1px solid #d1d5db;border-radius:8px;padding:8px 10px;font-size:13px">
                </div>
                <div>
                    <label style="display:block;font-size:13px;font-weight:500;color:#374151;margin-bottom:4px">Vendor</label>
                    <select name="vendor" style="width:100%;border:1px solid #d1d5db;border-radius:8px;padding:8px 10px;font-size:13px">
                        <option value="extreme-exos" selected>Extreme EXOS</option>
                    </select>
                </div>
            </div>
            <div style="margin-bottom:14px">
                <label style="display:block;font-size:13px;font-weight:500;color:#374151;margin-bottom:4px">Tipo de equipo</label>
                <input type="text" name="equipment_type"
                    value="{{ $generatedConfig->form_data['system']['mode'] ?? 'standalone' }}"
                    style="width:100%;border:1px solid #d1d5db;border-radius:8px;padding:8px 10px;font-size:13px">
            </div>
            <div style="margin-bottom:14px">
                <label style="display:block;font-size:13px;font-weight:500;color:#374151;margin-bottom:4px">Tags (separados por coma)</label>
                <input type="text" name="tags" placeholder="acceso, exos, generado"
                    style="width:100%;border:1px solid #d1d5db;border-radius:8px;padding:8px 10px;font-size:13px">
            </div>
            <div style="margin-bottom:20px">
                <label style="display:block;font-size:13px;font-weight:500;color:#374151;margin-bottom:4px">Notas</label>
                <textarea name="notes" rows="2"
                    style="width:100%;border:1px solid #d1d5db;border-radius:8px;padding:8px 10px;font-size:13px"
                    placeholder="Configuración generada desde formulario para {{ $generatedConfig->sysname }}"></textarea>
            </div>
            <div style="display:flex;justify-content:flex-end;gap:10px">
                <button type="button" onclick="document.getElementById('modal-save-ref').style.display='none'"
                    style="padding:8px 18px;border-radius:8px;border:1px solid #d1d5db;background:#fff;font-size:13px;cursor:pointer">
                    Cancelar
                </button>
                <button type="submit"
                    style="padding:8px 18px;border-radius:8px;background:#d97706;color:#fff;font-weight:700;font-size:13px;border:none;cursor:pointer">
                    Guardar Referencia
                </button>
            </div>
        </form>
    </div>
</div>
@endsection

@section('scripts')
<script>
const UPDATE_URL  = "{{ route('admin.config-builder.update-result', $generatedConfig) }}";
const REAUDIT_URL = "{{ route('admin.config-builder.re-audit', $generatedConfig) }}";
const CSRF_TOKEN  = document.querySelector('meta[name="csrf-token"]').content;
let editMode = false;
let originalVal = null;

// ── Copiar ────────────────────────────────────────────────
function copyResult() {
    const text = document.getElementById('result-text').value;
    if (!text) return;
    navigator.clipboard?.writeText(text)
        .then(() => showToast('✓ Copiado al portapapeles'))
        .catch(() => fallbackCopy(text));
}
function fallbackCopy(text) {
    const el = document.getElementById('result-text');
    el.removeAttribute('readonly');
    el.select();
    document.execCommand('copy');
    el.setAttribute('readonly', '');
    showToast('✓ Copiado');
}
function showToast(msg) {
    const t = document.createElement('div');
    t.textContent = msg;
    t.style.cssText = 'position:fixed;bottom:24px;right:24px;background:#1e293b;color:#fff;padding:10px 18px;border-radius:8px;font-size:13px;z-index:9999;animation:fadeIn .2s';
    document.body.appendChild(t);
    setTimeout(() => t.remove(), 2500);
}

// ── Edición ───────────────────────────────────────────────
function toggleEditMode() {
    if (!editMode) {
        editMode = true;
        originalVal = document.getElementById('result-text').value;
        document.getElementById('result-text').removeAttribute('readonly');
        document.getElementById('result-text').focus();
        document.getElementById('edit-toolbar').style.display = 'flex';
    } else {
        cancelEditMode();
    }
}
function cancelEditMode() {
    document.getElementById('result-text').value = originalVal;
    document.getElementById('result-text').setAttribute('readonly', '');
    document.getElementById('edit-toolbar').style.display = 'none';
    editMode = false;
}
async function saveResult() {
    const text = document.getElementById('result-text').value;
    try {
        const r = await fetch(UPDATE_URL, {
            method: 'PATCH',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': CSRF_TOKEN },
            body: JSON.stringify({ result_config: text }),
        });
        const json = await r.json();
        if (json.success) {
            originalVal = text;
            document.getElementById('result-text').setAttribute('readonly', '');
            document.getElementById('edit-toolbar').style.display = 'none';
            document.getElementById('edited-badge').style.display = 'inline';
            editMode = false;
            showToast('✓ Configuración guardada');
        } else {
            alert('Error al guardar: ' + (json.message || 'desconocido'));
        }
    } catch (e) {
        alert('Error de red: ' + e.message);
    }
}

// ── Re-auditar ────────────────────────────────────────────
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

// Cerrar modal al hacer click fuera
document.getElementById('modal-save-ref').addEventListener('click', function(e) {
    if (e.target === this) this.style.display = 'none';
});
</script>
@endsection
