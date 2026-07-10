@extends('layouts.admin')

@section('title', 'Nueva Configuración EXOS')

@section('content')
@php
    $stepLabels = ['Sistema', 'VLANs', 'Puertos', 'Servicios', 'Usuarios & Extra'];
@endphp

<style>
:root {
    --primary: #2563eb;
    --primary-light: #eff6ff;
    --border: #e5e7eb;
    --muted: #6b7280;
    --warn-bg: #fef9c3;
    --warn-border: #fde047;
    --warn-txt: #713f12;
    --ok-bg: #f0fdf4;
    --ok-border: #bbf7d0;
}

.wizard-wrap  { max-width: 860px; margin: 0 auto; padding: 0 16px 40px; }

/* ── Barra de progreso ── */
.steps-bar    { display:flex; gap:0; margin-bottom:28px; border-radius:10px; overflow:hidden; border:1px solid var(--border); }
.step-item    { flex:1; text-align:center; padding:10px 6px; font-size:12px; font-weight:600;
                background:#f9fafb; color:var(--muted); border-right:1px solid var(--border); cursor:pointer; transition:.15s; }
.step-item:last-child { border-right:none; }
.step-item.active  { background:var(--primary); color:#fff; }
.step-item.done    { background:#d1fae5; color:#065f46; }
.step-num   { display:block; font-size:18px; font-weight:800; }

/* ── Paneles de paso ── */
.step-panel   { display:none; }
.step-panel.active { display:block; }

/* ── Secciones ── */
.form-section { background:#fff; border:1px solid var(--border); border-radius:10px;
                padding:20px 22px; margin-bottom:16px; }
.form-section h3 { font-size:14px; font-weight:700; color:#111827; margin:0 0 14px;
                    padding-bottom:8px; border-bottom:1px solid var(--border); display:flex; align-items:center; gap:8px; }

/* ── Grid de campos ── */
.field-grid-2 { display:grid; grid-template-columns:1fr 1fr; gap:12px; }
.field-grid-3 { display:grid; grid-template-columns:1fr 1fr 1fr; gap:10px; }
.field-grid-4 { display:grid; grid-template-columns:1fr 1fr 1fr 1fr; gap:8px; }

.field-group  { display:flex; flex-direction:column; gap:4px; }
.field-group label { font-size:12px; font-weight:600; color:#374151; }
.field-group input, .field-group select, .field-group textarea {
    border:1px solid var(--border); border-radius:7px; padding:7px 10px;
    font-size:13px; font-family:inherit; width:100%; box-sizing:border-box; }
.field-group input:focus, .field-group select:focus, .field-group textarea:focus {
    outline:none; border-color:var(--primary); box-shadow:0 0 0 2px rgba(37,99,235,.12); }

/* ── Tabla dinámica ── */
.dyn-table    { width:100%; border-collapse:collapse; font-size:13px; }
.dyn-table th { background:#f9fafb; padding:7px 10px; text-align:left; font-size:11px;
                font-weight:700; color:var(--muted); text-transform:uppercase; border-bottom:1px solid var(--border); }
.dyn-table td { padding:5px 6px; border-bottom:1px solid #f3f4f6; vertical-align:middle; }
.dyn-table tr:last-child td { border-bottom:none; }
.dyn-table input, .dyn-table select {
    border:1px solid var(--border); border-radius:5px; padding:5px 8px;
    font-size:12px; width:100%; box-sizing:border-box; }

/* ── Botones ── */
.btn-add      { display:inline-flex; align-items:center; gap:5px; padding:6px 14px;
                border-radius:7px; font-size:12px; font-weight:600; cursor:pointer;
                background:var(--primary-light); color:var(--primary); border:1px solid #93c5fd; }
.btn-del      { padding:4px 8px; border-radius:5px; background:#fee2e2; color:#b91c1c;
                border:none; cursor:pointer; font-size:12px; }
.btn-nav      { padding:9px 22px; border-radius:8px; font-size:13px; font-weight:700; cursor:pointer; border:none; }
.btn-prev     { background:#f3f4f6; color:#374151; }
.btn-next     { background:var(--primary); color:#fff; }
.btn-submit   { background:#16a34a; color:#fff; }

.nav-row      { display:flex; justify-content:space-between; align-items:center;
                margin-top:20px; padding-top:16px; border-top:1px solid var(--border); }

/* ── Checkbox ── */
.toggle-row   { display:flex; align-items:center; gap:10px; font-size:13px; color:#374151; padding:6px 0; }
.toggle-row input[type=checkbox] { width:16px; height:16px; cursor:pointer; accent-color:var(--primary); }

/* ── Info tip ── */
.tip { background:var(--primary-light); border:1px solid #bfdbfe; border-radius:7px;
       padding:8px 12px; font-size:12px; color:#1e40af; margin-bottom:12px; }

/* ── Provider selector ── */
.provider-wrap { display:flex; align-items:center; gap:8px; padding:8px 12px;
                 background:#f9fafb; border:1px solid var(--border); border-radius:8px; }
.provider-dot  { width:8px; height:8px; border-radius:50%; flex-shrink:0; }
.dot-online    { background:#16a34a; }
.dot-offline   { background:#dc2626; }
.provider-label { font-size:12px; font-weight:600; }
.provider-select { font-size:12px; padding:4px 8px; border-radius:6px;
                   border:1px solid var(--border); background:#fff; cursor:pointer; }

@media (max-width: 640px) {
    .field-grid-2, .field-grid-3, .field-grid-4 { grid-template-columns:1fr; }
}
</style>

<div class="wizard-wrap">

    {{-- Cabecera ── --}}
    <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:10px;margin-bottom:20px">
        <div>
            <h1 style="font-size:20px;font-weight:800;color:#111827;margin:0">Nueva Configuración EXOS</h1>
            <p style="font-size:13px;color:var(--muted);margin:3px 0 0">
                Completa el formulario para generar una configuración lista para implementar.
            </p>
        </div>
        {{-- Selector de proveedor ── --}}
        <div class="provider-wrap">
            <span class="provider-dot {{ $provider === 'anthropic' ? 'dot-online' : 'dot-offline' }}" id="provider-dot"></span>
            <span class="provider-label" id="provider-label">
                {{ $provider === 'anthropic' ? '☁ API Anthropic' : '⬡ Ollama local' }}
            </span>
            <select class="provider-select" id="provider-select" onchange="setProvider(this.value)">
                <option value="auto"      {{ !session('provider_override') ? 'selected' : '' }}>⟳ Auto</option>
                <option value="anthropic" {{ session('provider_override') === 'anthropic' ? 'selected' : '' }}>☁ API Anthropic</option>
                <option value="ollama"    {{ session('provider_override') === 'ollama'    ? 'selected' : '' }}>⬡ Ollama local</option>
            </select>
        </div>
    </div>

    {{-- Errores ── --}}
    @if($errors->any())
    <div style="background:#fee2e2;border:1px solid #fca5a5;border-radius:8px;padding:12px 16px;margin-bottom:16px;font-size:13px;color:#b91c1c">
        <strong>Por favor corrige los siguientes errores:</strong>
        <ul style="margin:6px 0 0 16px">
            @foreach($errors->all() as $e) <li>{{ $e }}</li> @endforeach
        </ul>
    </div>
    @endif

    {{-- Barra de pasos ── --}}
    <div class="steps-bar" id="steps-bar">
        @foreach($stepLabels as $i => $label)
        <div class="step-item {{ $i === 0 ? 'active' : '' }}" onclick="goStep({{ $i }})" id="step-btn-{{ $i }}">
            <span class="step-num">{{ $i + 1 }}</span>
            {{ $label }}
        </div>
        @endforeach
    </div>

    <form method="POST" action="{{ route('admin.config-builder.store') }}" id="builder-form">
    @csrf

    {{-- Campo nombre del proyecto (siempre visible) ── --}}
    <div class="form-section" style="margin-bottom:16px">
        <div class="field-group">
            <label>Nombre del proyecto / configuración *</label>
            <input type="text" name="name" value="{{ old('name') }}"
                placeholder="Ej: SW-ACCESO-EDIFICIO-A" required maxlength="120">
        </div>
    </div>

    {{-- ══════════════════════════════════════════════
         PASO 1 — SISTEMA
    ══════════════════════════════════════════════ --}}
    <div class="step-panel active" id="panel-0">

        <div class="form-section">
            <h3>⚙ Información del Sistema
                <span style="font-size:11px;font-weight:400;color:var(--muted)">Module devmgr</span>
            </h3>
            <div class="field-grid-2" style="margin-bottom:12px">
                <div class="field-group">
                    <label>SysName (Hostname) *</label>
                    <input type="text" name="system[sysname]" value="{{ old('system.sysname') }}"
                        placeholder="SW-ACCESO-01" required maxlength="64">
                </div>
                <div class="field-group">
                    <label>SysLocation (Ubicación)</label>
                    <input type="text" name="system[syslocation]" value="{{ old('system.syslocation') }}"
                        placeholder="Edificio A, Piso 2, Rack 03" maxlength="120">
                </div>
            </div>
            <div class="field-grid-3">
                <div class="field-group">
                    <label>Número de serie</label>
                    <input type="text" name="system[serial]" value="{{ old('system.serial') }}"
                        placeholder="1234567890" maxlength="40">
                </div>
                <div class="field-group">
                    <label>Total de puertos</label>
                    <select name="system[port_count]">
                        @foreach([8, 12, 16, 24, 28, 48, 52] as $p)
                        <option value="{{ $p }}" {{ old('system.port_count', 48) == $p ? 'selected' : '' }}>{{ $p }} puertos</option>
                        @endforeach
                    </select>
                </div>
                <div class="field-group">
                    <label>Modo de operación</label>
                    <select name="system[mode]" id="sys-mode" onchange="toggleStack()">
                        <option value="standalone" {{ old('system.mode') !== 'stack' ? 'selected' : '' }}>Standalone</option>
                        <option value="stack"      {{ old('system.mode') === 'stack' ? 'selected' : '' }}>Stack</option>
                    </select>
                </div>
            </div>
            <div id="stack-count-row" style="margin-top:10px;display:{{ old('system.mode') === 'stack' ? 'block' : 'none' }}">
                <div class="field-group" style="max-width:180px">
                    <label>Número de unidades en stack</label>
                    <input type="number" name="system[stack_count]" value="{{ old('system.stack_count', 2) }}" min="2" max="8">
                </div>
            </div>
        </div>

        <div class="nav-row">
            <span></span>
            <button type="button" class="btn-nav btn-next" onclick="goStep(1)">Siguiente: VLANs →</button>
        </div>
    </div>

    {{-- ══════════════════════════════════════════════
         PASO 2 — VLANs
    ══════════════════════════════════════════════ --}}
    <div class="step-panel" id="panel-1">

        <div class="form-section">
            <h3>🏷 VLANs
                <span style="font-size:11px;font-weight:400;color:var(--muted)">Module vlan</span>
            </h3>
            <div class="tip">
                Agrega todas las VLANs del switch. La asignación de puertos se realiza en el paso siguiente.
                Las VLANs con IP deben tener máscara.
            </div>

            <table class="dyn-table" id="vlan-table">
                <thead>
                    <tr>
                        <th style="width:32%">Nombre</th>
                        <th style="width:14%">Tag (ID)</th>
                        <th style="width:22%">IP Address</th>
                        <th style="width:18%">Máscara</th>
                        <th style="width:10%">IP Fwd</th>
                        <th style="width:4%"></th>
                    </tr>
                </thead>
                <tbody id="vlan-rows">
                    @if(old('vlans'))
                        @foreach(old('vlans') as $i => $v)
                        <tr>
                            <td><input type="text"    name="vlans[{{ $i }}][name]"         value="{{ $v['name'] ?? '' }}"  placeholder="Sistemas" maxlength="32"></td>
                            <td><input type="number"  name="vlans[{{ $i }}][tag]"          value="{{ $v['tag'] ?? '' }}"   placeholder="100" min="1" max="4094"></td>
                            <td><input type="text"    name="vlans[{{ $i }}][ip]"           value="{{ $v['ip'] ?? '' }}"    placeholder="192.168.1.1"></td>
                            <td><input type="text"    name="vlans[{{ $i }}][mask]"         value="{{ $v['mask'] ?? '' }}"  placeholder="255.255.255.0"></td>
                            <td style="text-align:center"><input type="checkbox" name="vlans[{{ $i }}][ipforwarding]" value="1" {{ !empty($v['ipforwarding']) ? 'checked' : '' }}></td>
                            <td><button type="button" class="btn-del" onclick="delRow(this)">✕</button></td>
                        </tr>
                        @endforeach
                    @endif
                </tbody>
            </table>
            <button type="button" class="btn-add" style="margin-top:10px" onclick="addVlan()">+ Agregar VLAN</button>
        </div>

        <div class="nav-row">
            <button type="button" class="btn-nav btn-prev" onclick="goStep(0)">← Sistema</button>
            <button type="button" class="btn-nav btn-next" onclick="goStep(2)">Siguiente: Puertos →</button>
        </div>
    </div>

    {{-- ══════════════════════════════════════════════
         PASO 3 — PUERTOS
    ══════════════════════════════════════════════ --}}
    <div class="step-panel" id="panel-2">

        {{-- Asignación de puertos ── --}}
        <div class="form-section">
            <h3>🔌 Asignación de Puertos por VLAN
                <span style="font-size:11px;font-weight:400;color:var(--muted)">Module vlan — add ports</span>
            </h3>
            <div class="tip">
                Usa notación EXOS para rangos: <strong>1-5,8,10-15</strong><br>
                Una misma VLAN puede tener múltiples filas (ej: una para untagged, otra para tagged).
            </div>
            <table class="dyn-table" id="assign-table">
                <thead>
                    <tr>
                        <th style="width:35%">VLAN</th>
                        <th style="width:40%">Puertos</th>
                        <th style="width:18%">Modo</th>
                        <th style="width:7%"></th>
                    </tr>
                </thead>
                <tbody id="assign-rows">
                    @if(old('port_assignments'))
                        @foreach(old('port_assignments') as $i => $a)
                        <tr>
                            <td>
                                <input type="text" name="port_assignments[{{ $i }}][vlan]"  value="{{ $a['vlan'] ?? '' }}"  placeholder="Nombre de VLAN" list="vlan-datalist-{{ $i }}">
                                <datalist id="vlan-datalist-{{ $i }}"></datalist>
                            </td>
                            <td><input type="text" name="port_assignments[{{ $i }}][ports]" value="{{ $a['ports'] ?? '' }}" placeholder="1-5,8,10-15" maxlength="512"></td>
                            <td>
                                <select name="port_assignments[{{ $i }}][mode]">
                                    <option value="untagged" {{ ($a['mode'] ?? '') === 'untagged' ? 'selected' : '' }}>untagged</option>
                                    <option value="tagged"   {{ ($a['mode'] ?? '') === 'tagged'   ? 'selected' : '' }}>tagged</option>
                                </select>
                            </td>
                            <td><button type="button" class="btn-del" onclick="delRow(this)">✕</button></td>
                        </tr>
                        @endforeach
                    @endif
                </tbody>
            </table>
            <button type="button" class="btn-add" style="margin-top:10px" onclick="addAssignment()">+ Agregar asignación</button>
        </div>

        {{-- Puertos individuales ── --}}
        <div class="form-section">
            <h3>⚡ Configuración de Puertos Individuales
                <span style="font-size:11px;font-weight:400;color:var(--muted)">Module poe / port config</span>
            </h3>
            <div class="field-grid-2">
                <div class="field-group">
                    <label>Deshabilitar puertos (disable port)</label>
                    <input type="text" name="ports[disabled]" value="{{ old('ports.disabled') }}"
                        placeholder="3,5-7,10" maxlength="256">
                </div>
                <div class="field-group">
                    <label>Deshabilitar PoE / inline-power</label>
                    <input type="text" name="ports[poe_disabled]" value="{{ old('ports.poe_disabled') }}"
                        placeholder="3,5,6" maxlength="256">
                </div>
            </div>

            {{-- Descripciones de puertos ── --}}
            <div style="margin-top:14px">
                <label style="font-size:12px;font-weight:600;color:#374151;display:block;margin-bottom:8px">
                    Descripción de puertos (opcional)
                </label>
                <table class="dyn-table" id="port-desc-table">
                    <thead>
                        <tr>
                            <th style="width:25%">Puerto(s)</th>
                            <th style="width:75%">Descripción</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody id="port-desc-rows">
                        @if(old('ports.descriptions'))
                        @foreach(old('ports.descriptions') as $i => $d)
                        <tr>
                            <td><input type="text" name="ports[descriptions][{{ $i }}][port]"        value="{{ $d['port'] ?? '' }}"        placeholder="1"></td>
                            <td><input type="text" name="ports[descriptions][{{ $i }}][description]" value="{{ $d['description'] ?? '' }}" placeholder="Uplink al core"></td>
                            <td><button type="button" class="btn-del" onclick="delRow(this)">✕</button></td>
                        </tr>
                        @endforeach
                        @endif
                    </tbody>
                </table>
                <button type="button" class="btn-add" style="margin-top:8px" onclick="addPortDesc()">+ Descripción</button>
            </div>
        </div>

        <div class="nav-row">
            <button type="button" class="btn-nav btn-prev" onclick="goStep(1)">← VLANs</button>
            <button type="button" class="btn-nav btn-next" onclick="goStep(3)">Siguiente: Servicios →</button>
        </div>
    </div>

    {{-- ══════════════════════════════════════════════
         PASO 4 — SERVICIOS & SEGURIDAD
    ══════════════════════════════════════════════ --}}
    <div class="step-panel" id="panel-3">

        {{-- Routing ── --}}
        <div class="form-section">
            <h3>🛣 Routing
                <span style="font-size:11px;font-weight:400;color:var(--muted)">Module rtmgr</span>
            </h3>
            <div class="field-group" style="max-width:300px">
                <label>Default Gateway (IP del router)</label>
                <input type="text" name="routing[default_gateway]" value="{{ old('routing.default_gateway') }}"
                    placeholder="192.168.1.1">
            </div>
        </div>

        {{-- Seguridad ── --}}
        <div class="form-section">
            <h3>🔒 Seguridad
                <span style="font-size:11px;font-weight:400;color:var(--muted)">Module exsshd / telnetd / thttpd</span>
            </h3>
            <div class="toggle-row">
                <input type="hidden"   name="security[ssh2]"    value="0">
                <input type="checkbox" name="security[ssh2]"    value="1" id="chk-ssh"
                    {{ old('security.ssh2', '1') != '0' ? 'checked' : '' }}>
                <label for="chk-ssh"><strong>Habilitar SSH2</strong> — <code>enable ssh2</code></label>
            </div>
            <div class="toggle-row">
                <input type="hidden"   name="security[telnet]"  value="1">
                <input type="checkbox" name="security[telnet]"  value="0" id="chk-tel"
                    {{ old('security.telnet', '0') === '0' ? 'checked' : '' }}>
                <label for="chk-tel"><strong>Deshabilitar Telnet</strong> — <code>disable telnet</code> (recomendado)</label>
            </div>
            <div class="toggle-row">
                <input type="hidden"   name="security[web_http]" value="1">
                <input type="checkbox" name="security[web_http]" value="0" id="chk-web"
                    {{ old('security.web_http', '0') === '0' ? 'checked' : '' }}>
                <label for="chk-web"><strong>Deshabilitar Web HTTP</strong> — <code>disable web http</code> (recomendado)</label>
            </div>
        </div>

        {{-- Syslog ── --}}
        <div class="form-section">
            <h3>📋 Syslog
                <span style="font-size:11px;font-weight:400;color:var(--muted)">Module ems</span>
            </h3>
            <div class="field-group" style="max-width:300px">
                <label>IP del servidor Syslog</label>
                <input type="text" name="services[syslog_server]" value="{{ old('services.syslog_server') }}"
                    placeholder="172.22.50.251">
            </div>
        </div>

        {{-- NTP ── --}}
        <div class="form-section">
            <h3>⏰ NTP / SNTP
                <span style="font-size:11px;font-weight:400;color:var(--muted)">Module netTools</span>
            </h3>
            <div class="field-grid-2">
                <div class="field-group">
                    <label>Servidor NTP primario</label>
                    <input type="text" name="services[ntp_primary]" value="{{ old('services.ntp_primary') }}"
                        placeholder="10.2.2.148">
                </div>
                <div class="field-group">
                    <label>Servidor NTP secundario</label>
                    <input type="text" name="services[ntp_secondary]" value="{{ old('services.ntp_secondary') }}"
                        placeholder="10.2.2.149">
                </div>
            </div>
        </div>

        {{-- STP ── --}}
        <div class="form-section">
            <h3>🌳 STP
                <span style="font-size:11px;font-weight:400;color:var(--muted)">Module stp</span>
            </h3>
            <div class="toggle-row" style="margin-bottom:10px">
                <input type="hidden"   name="stp[enabled]" value="0">
                <input type="checkbox" name="stp[enabled]" value="1" id="chk-stp" onchange="toggleStpMode()"
                    {{ old('stp.enabled') ? 'checked' : '' }}>
                <label for="chk-stp"><strong>Habilitar STP</strong></label>
            </div>
            <div id="stp-mode-row" style="display:{{ old('stp.enabled') ? 'block' : 'none' }};max-width:200px">
                <div class="field-group">
                    <label>Modo STP</label>
                    <select name="stp[mode]">
                        <option value="dot1d" {{ old('stp.mode', 'dot1d') === 'dot1d' ? 'selected' : '' }}>dot1d (STP)</option>
                        <option value="dot1w" {{ old('stp.mode') === 'dot1w'          ? 'selected' : '' }}>dot1w (RSTP)</option>
                        <option value="mstp"  {{ old('stp.mode') === 'mstp'           ? 'selected' : '' }}>MSTP</option>
                    </select>
                </div>
            </div>
        </div>

        <div class="nav-row">
            <button type="button" class="btn-nav btn-prev" onclick="goStep(2)">← Puertos</button>
            <button type="button" class="btn-nav btn-next" onclick="goStep(4)">Siguiente: Usuarios & Extra →</button>
        </div>
    </div>

    {{-- ══════════════════════════════════════════════
         PASO 5 — USUARIOS, SNMP & EXTRA
    ══════════════════════════════════════════════ --}}
    <div class="step-panel" id="panel-4">

        {{-- Usuarios ── --}}
        <div class="form-section">
            <h3>👤 Usuarios Locales
                <span style="font-size:11px;font-weight:400;color:var(--muted)">Module aaa</span>
            </h3>
            <div class="tip">Las contraseñas se incluyen en el prompt al modelo para generar el comando <code>configure account</code>. No se almacenan en la base de datos de forma separada.</div>
            <table class="dyn-table" id="users-table">
                <thead>
                    <tr>
                        <th style="width:35%">Usuario</th>
                        <th style="width:25%">Tipo</th>
                        <th style="width:35%">Contraseña</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody id="users-rows">
                    @if(old('users'))
                    @foreach(old('users') as $i => $u)
                    <tr>
                        <td><input type="text"     name="users[{{ $i }}][username]" value="{{ $u['username'] ?? '' }}" placeholder="admin"></td>
                        <td>
                            <select name="users[{{ $i }}][role]">
                                <option value="admin" {{ ($u['role'] ?? '') === 'admin' ? 'selected' : '' }}>admin</option>
                                <option value="user"  {{ ($u['role'] ?? '') === 'user'  ? 'selected' : '' }}>user</option>
                            </select>
                        </td>
                        <td><input type="text" name="users[{{ $i }}][password]" value="{{ $u['password'] ?? '' }}" placeholder="contraseña"></td>
                        <td><button type="button" class="btn-del" onclick="delRow(this)">✕</button></td>
                    </tr>
                    @endforeach
                    @endif
                </tbody>
            </table>
            <button type="button" class="btn-add" style="margin-top:10px" onclick="addUser()">+ Agregar usuario</button>
        </div>

        {{-- SNMP ── --}}
        <div class="form-section">
            <h3>📡 SNMP v3 (opcional)
                <span style="font-size:11px;font-weight:400;color:var(--muted)">Module snmpMaster</span>
            </h3>
            <div class="toggle-row" style="margin-bottom:12px">
                <input type="hidden"   name="snmp[enabled]" value="0">
                <input type="checkbox" name="snmp[enabled]" value="1" id="chk-snmp" onchange="toggleSnmp()"
                    {{ old('snmp.enabled') ? 'checked' : '' }}>
                <label for="chk-snmp"><strong>Configurar SNMPv3</strong></label>
            </div>
            <div id="snmp-fields" style="display:{{ old('snmp.enabled') ? 'block' : 'none' }}">
                <div class="field-grid-2" style="margin-bottom:10px">
                    <div class="field-group">
                        <label>Usuario SNMP</label>
                        <input type="text" name="snmp[username]" value="{{ old('snmp.username') }}" placeholder="redesAdmin">
                    </div>
                    <div class="field-group">
                        <label>Grupo SNMP</label>
                        <input type="text" name="snmp[group]" value="{{ old('snmp.group') }}" placeholder="xiqse_grp">
                    </div>
                </div>
                <div class="field-grid-2" style="margin-bottom:10px">
                    <div class="field-group">
                        <label>Contraseña Auth (SHA)</label>
                        <input type="text" name="snmp[auth_password]" value="{{ old('snmp.auth_password') }}" placeholder="authpass123">
                    </div>
                    <div class="field-group">
                        <label>Contraseña Priv (AES-128)</label>
                        <input type="text" name="snmp[priv_password]" value="{{ old('snmp.priv_password') }}" placeholder="privpass123">
                    </div>
                </div>
                <div class="field-group" style="max-width:300px">
                    <label>IP del servidor de traps</label>
                    <input type="text" name="snmp[trap_host]" value="{{ old('snmp.trap_host') }}" placeholder="172.22.50.251">
                </div>
            </div>
        </div>

        {{-- Configuración adicional ── --}}
        <div class="form-section">
            <h3>📝 Configuración Adicional (opcional)
                <span style="font-size:11px;font-weight:400;color:var(--muted)">Bloques EXOS no cubiertos por el formulario</span>
            </h3>
            <div class="tip">
                Pega aquí cualquier bloque de configuración EXOS adicional que el formulario no cubre
                (EAPS, ELRP, LLDP, NetLogin, etc.). El modelo la integrará en la configuración final.
            </div>
            <div class="field-group">
                <label>Comandos EXOS adicionales</label>
                <textarea name="extra_config" rows="8" placeholder="# Module eaps configuration.&#10;enable eaps&#10;...">{{ old('extra_config') }}</textarea>
            </div>
        </div>

        {{-- Resumen antes de generar ── --}}
        <div style="background:#f0fdf4;border:1px solid #bbf7d0;border-radius:10px;padding:16px 20px;margin-bottom:8px">
            <strong style="font-size:13px;color:#065f46">✓ Listo para generar</strong>
            <p style="font-size:12px;color:#374151;margin:6px 0 0">
                Al hacer clic en <strong>Generar Configuración</strong>, el sistema enviará los datos al modelo de IA
                y generará la configuración EXOS. Esto puede tomar entre 15 y 60 segundos.
            </p>
        </div>

        <div class="nav-row">
            <button type="button" class="btn-nav btn-prev" onclick="goStep(3)">← Servicios</button>
            <button type="submit" class="btn-nav btn-submit" id="btn-submit">
                ⚡ Generar Configuración
            </button>
        </div>
    </div>

    </form>

    {{-- ── Overlay de progreso de generación ──────────────────── --}}
    <div id="generation-overlay"
         style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.55);z-index:9999;
                align-items:center;justify-content:center;">
        <div style="background:#fff;border-radius:16px;padding:36px 44px;text-align:center;
                    max-width:420px;width:90%;box-shadow:0 24px 80px rgba(0,0,0,.35);">
            <div style="font-size:40px;margin-bottom:14px" id="gen-icon">⚡</div>
            <h3 style="font-size:16px;font-weight:800;color:#111827;margin:0 0 6px">
                Generando configuración EXOS
            </h3>
            <p style="font-size:13px;color:#6b7280;margin:0 0 18px;min-height:20px" id="gen-status">
                Enviando datos al modelo de IA…
            </p>
            <div style="height:6px;background:#e5e7eb;border-radius:3px;overflow:hidden;margin-bottom:8px">
                <div id="gen-bar"
                     style="height:100%;background:#2563eb;border-radius:3px;width:0%;transition:width .6s ease"></div>
            </div>
            <p style="font-size:11px;color:#9ca3af;margin:10px 0 0">
                Este proceso puede tomar entre 30 y 120 segundos
            </p>
        </div>
    </div>

</div>

@endsection

@section('scripts')
<script>
// ─── Navegación entre pasos ───────────────────────────────
let currentStep = 0;
const TOTAL = 5;

function goStep(n) {
    document.getElementById('panel-' + currentStep).classList.remove('active');
    document.getElementById('step-btn-' + currentStep).classList.remove('active');
    if (n > currentStep) document.getElementById('step-btn-' + currentStep).classList.add('done');

    currentStep = n;
    document.getElementById('panel-' + n).classList.add('active');
    document.getElementById('step-btn-' + n).classList.add('active');
    window.scrollTo({ top: 0, behavior: 'smooth' });
}

// ─── Stack toggle ─────────────────────────────────────────
function toggleStack() {
    const mode = document.getElementById('sys-mode').value;
    document.getElementById('stack-count-row').style.display = mode === 'stack' ? 'block' : 'none';
}

// ─── STP mode toggle ──────────────────────────────────────
function toggleStpMode() {
    const chk = document.getElementById('chk-stp').checked;
    document.getElementById('stp-mode-row').style.display = chk ? 'block' : 'none';
}

// ─── SNMP toggle ─────────────────────────────────────────
function toggleSnmp() {
    const chk = document.getElementById('chk-snmp').checked;
    document.getElementById('snmp-fields').style.display = chk ? 'block' : 'none';
}

// ─── Añadir VLAN ──────────────────────────────────────────
let vlanIdx = {{ old('vlans') ? count(old('vlans')) : 0 }};

function addVlan() {
    const i   = vlanIdx++;
    const row = document.createElement('tr');
    row.innerHTML = `
        <td><input type="text"   name="vlans[${i}][name]"  placeholder="Sistemas" maxlength="32"></td>
        <td><input type="number" name="vlans[${i}][tag]"   placeholder="100" min="1" max="4094"></td>
        <td><input type="text"   name="vlans[${i}][ip]"    placeholder="192.168.1.1"></td>
        <td><input type="text"   name="vlans[${i}][mask]"  placeholder="255.255.255.0"></td>
        <td style="text-align:center"><input type="checkbox" name="vlans[${i}][ipforwarding]" value="1"></td>
        <td><button type="button" class="btn-del" onclick="delRow(this)">✕</button></td>
    `;
    document.getElementById('vlan-rows').appendChild(row);
    syncVlanNames();
}

// ─── Añadir asignación de puertos ────────────────────────
let assignIdx = {{ old('port_assignments') ? count(old('port_assignments')) : 0 }};

function addAssignment() {
    const i   = assignIdx++;
    const row = document.createElement('tr');
    row.innerHTML = `
        <td>
            <input type="text" name="port_assignments[${i}][vlan]" placeholder="Nombre de VLAN" list="vlan-names-dl">
        </td>
        <td><input type="text" name="port_assignments[${i}][ports]" placeholder="1-5,8,10-15" maxlength="512"></td>
        <td>
            <select name="port_assignments[${i}][mode]">
                <option value="untagged">untagged</option>
                <option value="tagged">tagged</option>
            </select>
        </td>
        <td><button type="button" class="btn-del" onclick="delRow(this)">✕</button></td>
    `;
    document.getElementById('assign-rows').appendChild(row);
}

// Datalist compartido para autocompletar nombres de VLANs
function syncVlanNames() {
    // Recolectar nombres de la tabla de VLANs
    const names = [];
    document.querySelectorAll('#vlan-rows input[name*="[name]"]').forEach(inp => {
        if (inp.value.trim()) names.push(inp.value.trim());
    });

    // Actualizar o crear el datalist global
    let dl = document.getElementById('vlan-names-dl');
    if (!dl) {
        dl = document.createElement('datalist');
        dl.id = 'vlan-names-dl';
        document.body.appendChild(dl);
    }
    dl.innerHTML = names.map(n => `<option value="${n}">`).join('');
}

// Sincronizar al tipear en los nombres de VLAN
document.getElementById('vlan-rows').addEventListener('input', e => {
    if (e.target.name && e.target.name.includes('[name]')) syncVlanNames();
});

// ─── Añadir descripción de puerto ────────────────────────
let portDescIdx = {{ old('ports.descriptions') ? count(old('ports.descriptions')) : 0 }};

function addPortDesc() {
    const i   = portDescIdx++;
    const row = document.createElement('tr');
    row.innerHTML = `
        <td><input type="text" name="ports[descriptions][${i}][port]"        placeholder="1"></td>
        <td><input type="text" name="ports[descriptions][${i}][description]" placeholder="Uplink al core"></td>
        <td><button type="button" class="btn-del" onclick="delRow(this)">✕</button></td>
    `;
    document.getElementById('port-desc-rows').appendChild(row);
}

// ─── Añadir usuario ───────────────────────────────────────
let userIdx = {{ old('users') ? count(old('users')) : 0 }};

function addUser() {
    const i   = userIdx++;
    const row = document.createElement('tr');
    row.innerHTML = `
        <td><input type="text" name="users[${i}][username]" placeholder="admin"></td>
        <td>
            <select name="users[${i}][role]">
                <option value="admin">admin</option>
                <option value="user">user</option>
            </select>
        </td>
        <td><input type="text" name="users[${i}][password]" placeholder="contraseña"></td>
        <td><button type="button" class="btn-del" onclick="delRow(this)">✕</button></td>
    `;
    document.getElementById('users-rows').appendChild(row);
}

// ─── Eliminar fila ────────────────────────────────────────
function delRow(btn) {
    btn.closest('tr').remove();
    syncVlanNames();
}

// ─── Overlay de progreso ─────────────────────────────────
const GEN_STAGES = [
    { status: 'Conectando con el modelo de IA…',         progress: 8,  delay: 0     },
    { status: 'Procesando datos del formulario…',         progress: 20, delay: 3000  },
    { status: 'Generando configuración de VLANs…',        progress: 36, delay: 10000 },
    { status: 'Configurando puertos y troncales…',        progress: 52, delay: 22000 },
    { status: 'Aplicando seguridad, usuarios y NTP…',     progress: 68, delay: 38000 },
    { status: 'Validando sintaxis EXOS…',                 progress: 82, delay: 58000 },
    { status: 'Finalizando y guardando resultado…',       progress: 94, delay: 80000 },
];

let genTimers = [];

function startGenerationOverlay() {
    const overlay = document.getElementById('generation-overlay');
    const status  = document.getElementById('gen-status');
    const bar     = document.getElementById('gen-bar');

    overlay.style.display = 'flex';

    GEN_STAGES.forEach(stage => {
        const t = setTimeout(() => {
            status.textContent  = stage.status;
            bar.style.width     = stage.progress + '%';
        }, stage.delay);
        genTimers.push(t);
    });
}

// CRITICAL FIX: usar evento 'submit' del form, NO onclick del botón.
// Si se pone btn.disabled=true en onclick, algunos navegadores cancelan el submit.
document.getElementById('builder-form').addEventListener('submit', function() {
    startGenerationOverlay();
    // Deshabilitar botón AQUÍ (después de que el submit ya está en cola) para evitar doble submit
    const btn = document.getElementById('btn-submit');
    btn.disabled = true;
});

// Init: sincronizar VLANs si hay datos de old()
syncVlanNames();

// ─── Selector de proveedor ────────────────────────────────
const SET_PROVIDER_URL = "{{ route('admin.provider.set') }}";
const CSRF = document.querySelector('meta[name="csrf-token"]').content;

async function setProvider(value) {
    try {
        await fetch(SET_PROVIDER_URL, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': CSRF },
            body: JSON.stringify({ provider: value }),
        });
        refreshProviderStatus();
    } catch (e) { console.error('Error cambiando proveedor', e); }
}

async function refreshProviderStatus() {
    try {
        const r    = await fetch("{{ route('admin.provider.status') }}");
        const data = await r.json();
        const dot  = document.getElementById('provider-dot');
        const lbl  = document.getElementById('provider-label');
        const sel  = document.getElementById('provider-select');

        // data.online = (provider resuelto === 'anthropic')
        // Sirve tanto para auto como para selección manual
        if (data.provider === 'anthropic') {
            dot.className   = 'provider-dot dot-online';
            lbl.textContent = data.manual ? '☁ API Anthropic (manual)' : '☁ API Anthropic (auto)';
        } else {
            dot.className   = 'provider-dot dot-offline';
            lbl.textContent = data.manual ? '⬡ Ollama local (manual)' : '⬡ Ollama local (auto)';
        }

        // Sincronizar select con el estado real del servidor
        sel.value = data.manual ? data.provider : 'auto';
    } catch (e) { /* sin conexión al servidor de estado */ }
}

// Verificar al cargar
refreshProviderStatus();
</script>
@endsection
