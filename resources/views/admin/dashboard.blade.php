@extends('layouts.admin')
@section('title', 'Dashboard — NetConverter')

@push('styles')
<style>
/* ── Layout general ── */
.dash { padding: 24px; width: 100%; box-sizing: border-box; }

.dash-title { font-size: 20px; font-weight: 700; color: #111827; }
.dash-sub   { font-size: 13px; color: #9ca3af; margin-top: 2px; }

/* ── Grid helpers ── */
.grid-4 { display: grid; grid-template-columns: repeat(4, 1fr); gap: 16px; }
.grid-3 { display: grid; grid-template-columns: repeat(3, 1fr); gap: 16px; }
.grid-2 { display: grid; grid-template-columns: repeat(2, 1fr); gap: 16px; }
@media (max-width: 1100px) { .grid-4 { grid-template-columns: repeat(2,1fr); } }
@media (max-width: 800px)  { .grid-4,.grid-3,.grid-2 { grid-template-columns: 1fr; } }

/* ── KPI Cards ── */
.kpi-card {
    background: #fff;
    border: 1px solid #e5e7eb;
    border-radius: 12px;
    padding: 20px;
    display: flex;
    flex-direction: column;
    gap: 6px;
    position: relative;
    overflow: hidden;
}
.kpi-card::before {
    content: '';
    position: absolute;
    top: 0; left: 0; right: 0;
    height: 3px;
    background: var(--kpi-accent, #e5e7eb);
    border-radius: 12px 12px 0 0;
}
.kpi-icon {
    width: 40px; height: 40px;
    border-radius: 10px;
    display: flex; align-items: center; justify-content: center;
    font-size: 18px;
    background: var(--kpi-icon-bg, #f3f4f6);
    color: var(--kpi-icon-clr, #6b7280);
    margin-bottom: 4px;
}
.kpi-value { font-size: 32px; font-weight: 800; color: #111827; line-height: 1; }
.kpi-label { font-size: 12px; font-weight: 600; color: #6b7280; text-transform: uppercase; letter-spacing: .04em; }
.kpi-sub   { font-size: 12px; color: #9ca3af; margin-top: 2px; }
.kpi-delta {
    display: inline-flex; align-items: center; gap: 3px;
    font-size: 11px; font-weight: 600;
    padding: 2px 8px; border-radius: 99px;
}
.kpi-delta.up   { background: #d1fae5; color: #065f46; }
.kpi-delta.warn { background: #fef3c7; color: #92400e; }
.kpi-delta.gray { background: #f3f4f6; color: #6b7280; }

/* ── Panels ── */
.panel {
    background: #fff;
    border: 1px solid #e5e7eb;
    border-radius: 12px;
    overflow: hidden;
}
.panel-head {
    padding: 14px 18px;
    border-bottom: 1px solid #f3f4f6;
    display: flex; align-items: center; justify-content: space-between;
}
.panel-title { font-size: 14px; font-weight: 700; color: #111827; }
.panel-sub   { font-size: 11px; color: #9ca3af; }
.panel-body  { padding: 16px 18px; }

/* ── Vendor distribution bars ── */
.vendor-row {
    display: flex; align-items: center; gap: 10px;
    margin-bottom: 10px;
}
.vendor-row:last-child { margin-bottom: 0; }
.vendor-name { font-size: 12px; font-weight: 600; color: #374151; min-width: 130px; }
.vendor-bar-wrap { flex: 1; height: 8px; background: #f3f4f6; border-radius: 99px; overflow: hidden; }
.vendor-bar { height: 100%; border-radius: 99px; background: var(--bar-clr, #2563eb); transition: width .4s; }
.vendor-count { font-size: 12px; color: #6b7280; font-weight: 600; min-width: 28px; text-align: right; }

/* ── Status indicators ── */
.status-row {
    display: flex; align-items: center; gap: 10px;
    padding: 10px 0;
    border-bottom: 1px solid #f9fafb;
    font-size: 13px;
}
.status-row:last-child { border-bottom: none; }
.status-dot {
    width: 8px; height: 8px; border-radius: 50%;
    flex-shrink: 0;
}
.dot-green  { background: #22c55e; box-shadow: 0 0 0 3px #dcfce7; }
.dot-yellow { background: #f59e0b; box-shadow: 0 0 0 3px #fef3c7; }
.dot-red    { background: #ef4444; box-shadow: 0 0 0 3px #fee2e2; }
.dot-gray   { background: #9ca3af; box-shadow: 0 0 0 3px #f3f4f6; }
.status-label { flex: 1; color: #374151; font-weight: 500; }
.status-val { font-size: 12px; color: #6b7280; }

/* ── Recent table ── */
.rtable { width: 100%; border-collapse: collapse; font-size: 13px; }
.rtable th {
    padding: 9px 14px; background: #f9fafb;
    font-size: 11px; font-weight: 700; color: #9ca3af;
    text-transform: uppercase; letter-spacing: .04em;
    border-bottom: 1px solid #e5e7eb; text-align: left;
}
.rtable td { padding: 11px 14px; border-bottom: 1px solid #f3f4f6; color: #374151; }
.rtable tbody tr:last-child td { border-bottom: none; }
.rtable tbody tr:hover td { background: #f8faff; }

/* ── Badges ── */
.badge { display:inline-flex;align-items:center;gap:3px;padding:2px 8px;border-radius:99px;font-size:11px;font-weight:600; }
.badge-rag      { background:#d1fae5; color:#065f46; }
.badge-pending  { background:#fef3c7; color:#92400e; }
.badge-role     { background:#dbeafe; color:#1e40af; }
.badge-provider { background:#ede9fe; color:#5b21b6; }

/* ── Shortcuts ── */
.shortcut-grid { display: grid; grid-template-columns: repeat(4,1fr); gap: 12px; }
@media (max-width: 900px) { .shortcut-grid { grid-template-columns: repeat(2,1fr); } }
.shortcut-card {
    display: flex; flex-direction: column; align-items: center; justify-content: center;
    gap: 8px; padding: 20px 12px;
    background: #fff; border: 1px solid #e5e7eb; border-radius: 12px;
    text-decoration: none; color: #374151;
    font-size: 13px; font-weight: 600;
    text-align: center;
    transition: all .15s;
}
.shortcut-card:hover { background: #f0f9ff; border-color: #93c5fd; color: #1d4ed8; transform: translateY(-1px); }
.shortcut-icon { font-size: 24px; }

/* ── Trend sparkline ── */
.spark-wrap { display: flex; align-items: flex-end; gap: 4px; height: 40px; padding: 4px 0; }
.spark-bar {
    flex: 1; border-radius: 3px 3px 0 0;
    background: #dbeafe; min-height: 4px;
    position: relative;
    transition: background .1s;
}
.spark-bar:hover { background: #2563eb; }
.spark-bar[title]:hover::after {
    content: attr(title);
    position: absolute; bottom: calc(100% + 4px); left: 50%; transform: translateX(-50%);
    background: #111827; color: #fff; font-size: 10px; padding: 2px 6px;
    border-radius: 4px; white-space: nowrap; pointer-events: none;
}

/* ── Quality meter ── */
.quality-ring-wrap {
    display: flex; align-items: center; justify-content: center;
    flex-direction: column; gap: 6px; padding: 12px 0;
}
.quality-label { font-size: 13px; color: #6b7280; font-weight: 500; }
.quality-pct   { font-size: 36px; font-weight: 800; color: #111827; line-height: 1; }
.quality-sub   { font-size: 11px; color: #9ca3af; }

/* Progress bar */
.prog-wrap { background: #f3f4f6; border-radius: 99px; height: 8px; overflow: hidden; margin-bottom: 4px; }
.prog-bar  { height: 100%; border-radius: 99px; }
</style>
@endpush

@section('content')
<div class="dash">

    {{-- ── Encabezado ── --}}
    <div style="display:flex;align-items:flex-start;justify-content:space-between;flex-wrap:wrap;gap:12px;margin-bottom:24px">
        <div>
            <div class="dash-title">Dashboard</div>
            <div class="dash-sub">Bienvenido, {{ Auth::user()->name }} · {{ now()->format('d/m/Y H:i') }}</div>
        </div>
        <a href="{{ route('admin.home') }}"
           style="display:inline-flex;align-items:center;gap:6px;padding:8px 18px;border-radius:8px;
                  background:#1a6b4a;color:#fff;font-size:13px;font-weight:600;text-decoration:none">
            <i class="ri-refresh-line"></i> Nueva conversión
        </a>
    </div>

    {{-- ── Fila 1: KPIs principales ── --}}
    <div class="grid-4" style="margin-bottom:20px">

        <div class="kpi-card" style="--kpi-accent:#2563eb;--kpi-icon-bg:#dbeafe;--kpi-icon-clr:#1d4ed8">
            <div class="kpi-icon"><i class="ri-refresh-line"></i></div>
            <div class="kpi-value">{{ $totalConversions }}</div>
            <div class="kpi-label">Total conversiones</div>
            <div class="kpi-sub">
                <span class="kpi-delta up">+{{ $thisWeek }} esta semana</span>
            </div>
        </div>

        <div class="kpi-card" style="--kpi-accent:#16a34a;--kpi-icon-bg:#dcfce7;--kpi-icon-clr:#15803d">
            <div class="kpi-icon"><i class="ri-checkbox-circle-line"></i></div>
            <div class="kpi-value">{{ $approvedRag }}</div>
            <div class="kpi-label">Aprobadas como RAG</div>
            <div class="kpi-sub">
                <span class="kpi-delta up">{{ $approvalRate }}% tasa de aprobación</span>
            </div>
        </div>

        <div class="kpi-card" style="--kpi-accent:#f59e0b;--kpi-icon-bg:#fef3c7;--kpi-icon-clr:#d97706">
            <div class="kpi-icon"><i class="ri-time-line"></i></div>
            <div class="kpi-value">{{ $pendingApproval }}</div>
            <div class="kpi-label">Pendientes de aprobar</div>
            <div class="kpi-sub">
                @if($pendingApproval > 0)
                    <span class="kpi-delta warn">Revisar en historial</span>
                @else
                    <span class="kpi-delta gray">Sin pendientes</span>
                @endif
            </div>
        </div>

        <div class="kpi-card" style="--kpi-accent:#7c3aed;--kpi-icon-bg:#ede9fe;--kpi-icon-clr:#6d28d9">
            <div class="kpi-icon"><i class="ri-brain-line"></i></div>
            <div class="kpi-value">{{ $ragDocs }}</div>
            <div class="kpi-label">Documentos RAG indexados</div>
            <div class="kpi-sub">
                <span class="kpi-delta gray">{{ $ragQueries }} consultas ejecutadas</span>
            </div>
        </div>

    </div>

    {{-- ── Fila 2: Distribución + Calidad + Estado ── --}}
    <div class="grid-3" style="margin-bottom:20px">

        {{-- Conversiones por vendor ──────────────────────────────────────── --}}
        <div class="panel">
            <div class="panel-head">
                <span class="panel-title"><i class="ri-bar-chart-2-line" style="color:#2563eb"></i> Conversiones por vendor</span>
                <span class="panel-sub">{{ $totalConversions }} total</span>
            </div>
            <div class="panel-body">
                @php
                    $vendorColors = [
                        'cisco-ios'    => '#2563eb',
                        'cisco-nxos'   => '#1d4ed8',
                        'huawei-vrp'   => '#dc2626',
                        'extreme-exos' => '#16a34a',
                        'aruba-oscx'   => '#d97706',
                    ];
                    $vendorLabels = [
                        'cisco-ios'    => 'Cisco IOS / IOS-XE',
                        'cisco-nxos'   => 'Cisco NX-OS',
                        'huawei-vrp'   => 'Huawei VRP',
                        'extreme-exos' => 'Extreme EXOS',
                        'aruba-oscx'   => 'Aruba OS-CX',
                    ];
                    $maxV = $byVendor->max('total') ?: 1;
                @endphp
                @forelse($byVendor as $slug => $row)
                <div class="vendor-row">
                    <span class="vendor-name">{{ $vendorLabels[$slug] ?? $slug }}</span>
                    <div class="vendor-bar-wrap">
                        <div class="vendor-bar"
                             style="width:{{ round(($row->total / $maxV)*100) }}%;
                                    --bar-clr:{{ $vendorColors[$slug] ?? '#6b7280' }}"></div>
                    </div>
                    <span class="vendor-count">{{ $row->total }}</span>
                </div>
                @empty
                <p style="color:#9ca3af;font-size:13px;text-align:center;padding:20px 0">Sin conversiones aún</p>
                @endforelse

                {{-- Por rol ─────────────────────────────────────────────── --}}
                @if($byRole->isNotEmpty())
                <div style="margin-top:16px;padding-top:14px;border-top:1px solid #f3f4f6">
                    <div style="font-size:11px;font-weight:700;color:#9ca3af;text-transform:uppercase;letter-spacing:.04em;margin-bottom:10px">
                        Por rol
                    </div>
                    @php
                        $roleLabels = ['access'=>'Acceso','distribution'=>'Distribución','core'=>'Core',
                                       'stack'=>'Stack','collapsed-core'=>'Core colapsado'];
                        $maxR = $byRole->max('total') ?: 1;
                    @endphp
                    @foreach($byRole as $row)
                    <div class="vendor-row">
                        <span class="vendor-name">{{ $roleLabels[$row->role] ?? $row->role }}</span>
                        <div class="vendor-bar-wrap">
                            <div class="vendor-bar" style="width:{{ round(($row->total/$maxR)*100) }}%;--bar-clr:#7c3aed"></div>
                        </div>
                        <span class="vendor-count">{{ $row->total }}</span>
                    </div>
                    @endforeach
                </div>
                @endif
            </div>
        </div>

        {{-- Calidad + Tendencia ──────────────────────────────────────────── --}}
        <div class="panel">
            <div class="panel-head">
                <span class="panel-title"><i class="ri-shield-check-line" style="color:#16a34a"></i> Calidad y tendencia</span>
            </div>
            <div class="panel-body">

                {{-- Tasa de aprobación ─────────────── --}}
                <div style="text-align:center;padding:12px 0 16px">
                    <div class="quality-pct">{{ $approvalRate }}%</div>
                    <div class="quality-label">Tasa de aprobación RAG</div>
                    <div class="quality-sub">{{ $approvedRag }} aprobadas de {{ $totalConversions }}</div>
                </div>
                <div class="prog-wrap" style="margin-bottom:16px">
                    <div class="prog-bar" style="width:{{ $approvalRate }}%;background:{{ $approvalRate >= 70 ? '#16a34a' : ($approvalRate >= 40 ? '#f59e0b' : '#ef4444') }}"></div>
                </div>

                {{-- Tendencia últimos 7 días ────────── --}}
                <div style="font-size:11px;font-weight:700;color:#9ca3af;text-transform:uppercase;letter-spacing:.04em;margin-bottom:8px">
                    Últimos 7 días
                </div>
                @php
                    $sparkDays  = collect();
                    $maxSpark   = max($dailyTrend->max() ?: 1, 1);
                    for ($i = 6; $i >= 0; $i--) {
                        $day   = now()->subDays($i)->format('Y-m-d');
                        $label = now()->subDays($i)->format('d/m');
                        $val   = $dailyTrend[$day] ?? 0;
                        $sparkDays->push(['day' => $label, 'val' => $val]);
                    }
                @endphp
                <div class="spark-wrap">
                    @foreach($sparkDays as $s)
                    <div class="spark-bar"
                         style="height:{{ max(round(($s['val']/$maxSpark)*100), 10) }}%"
                         title="{{ $s['day'] }}: {{ $s['val'] }}"></div>
                    @endforeach
                </div>
                <div style="display:flex;justify-content:space-between;font-size:10px;color:#9ca3af;margin-top:4px">
                    @foreach($sparkDays as $s)
                    <span>{{ $s['day'] }}</span>
                    @endforeach
                </div>

                {{-- Resumen mes ────────────────────── --}}
                <div style="margin-top:14px;padding-top:12px;border-top:1px solid #f3f4f6;
                            display:flex;gap:0;text-align:center">
                    <div style="flex:1;border-right:1px solid #f3f4f6">
                        <div style="font-size:20px;font-weight:800;color:#111827">{{ $thisWeek }}</div>
                        <div style="font-size:11px;color:#9ca3af">esta semana</div>
                    </div>
                    <div style="flex:1">
                        <div style="font-size:20px;font-weight:800;color:#111827">{{ $thisMonth }}</div>
                        <div style="font-size:11px;color:#9ca3af">último mes</div>
                    </div>
                </div>
            </div>
        </div>

        {{-- Estado del sistema ───────────────────────────────────────────── --}}
        <div class="panel">
            <div class="panel-head">
                <span class="panel-title"><i class="ri-server-line" style="color:#7c3aed"></i> Estado del sistema</span>
                <span id="provider-badge" class="badge badge-rag">cargando…</span>
            </div>
            <div class="panel-body">

                <div class="status-row">
                    <span class="status-dot" id="dot-internet"></span>
                    <span class="status-label">Conectividad internet</span>
                    <span class="status-val" id="lbl-internet">—</span>
                </div>
                <div class="status-row">
                    <span class="status-dot" id="dot-provider"></span>
                    <span class="status-label">Proveedor IA activo</span>
                    <span class="status-val" id="lbl-provider">—</span>
                </div>
                <div class="status-row">
                    <span class="status-dot dot-green"></span>
                    <span class="status-label">Referencias RAG activas</span>
                    <span class="status-val">{{ $activeRefs }} / {{ $totalRefs }}</span>
                </div>
                <div class="status-row">
                    <span class="status-dot dot-green"></span>
                    <span class="status-label">Documentos RAG indexados</span>
                    <span class="status-val">{{ $ragDocs }}</span>
                </div>
                <div class="status-row">
                    <span class="status-dot dot-green"></span>
                    <span class="status-label">Reglas de conversión</span>
                    <span class="status-val">{{ $conversionRules }}</span>
                </div>
                <div class="status-row">
                    <span class="status-dot dot-green"></span>
                    <span class="status-label">Restricciones conocidas</span>
                    <span class="status-val">{{ $restrictions }}</span>
                </div>

                {{-- Referencias por vendor ───── --}}
                @if($refsByVendor->isNotEmpty())
                <div style="margin-top:14px;padding-top:12px;border-top:1px solid #f3f4f6">
                    <div style="font-size:11px;font-weight:700;color:#9ca3af;text-transform:uppercase;letter-spacing:.04em;margin-bottom:8px">
                        Referencias RAG por vendor
                    </div>
                    @foreach($refsByVendor as $r)
                    <div style="display:flex;justify-content:space-between;font-size:12px;padding:3px 0;color:#374151">
                        <span>{{ $vendorLabels[$r->vendor] ?? $r->vendor }}</span>
                        <span style="font-weight:600;color:#7c3aed">{{ $r->total }}</span>
                    </div>
                    @endforeach
                </div>
                @endif

                {{-- Diccionario por vendor ────── --}}
                @if($commandsByVendor->isNotEmpty())
                <div style="margin-top:14px;padding-top:12px;border-top:1px solid #f3f4f6">
                    <div style="font-size:11px;font-weight:700;color:#9ca3af;text-transform:uppercase;letter-spacing:.04em;margin-bottom:8px">
                        Diccionario activo por vendor
                    </div>
                    @foreach($commandsByVendor as $c)
                    <div style="display:flex;justify-content:space-between;font-size:12px;padding:3px 0;color:#374151">
                        <span>{{ $vendorLabels[$c->vendor] ?? $c->vendor }}</span>
                        <span style="font-weight:600;color:#d97706">{{ $c->total }} cmds</span>
                    </div>
                    @endforeach
                </div>
                @endif
            </div>
        </div>

    </div>

    {{-- ── Fila 3: Conversiones recientes + Accesos rápidos ── --}}
    <div class="grid-2" style="margin-bottom:20px">

        {{-- Conversiones recientes ─────────────────────────────────────── --}}
        <div class="panel" style="grid-column: span 1">
            <div class="panel-head">
                <span class="panel-title"><i class="ri-history-line" style="color:#2563eb"></i> Conversiones recientes</span>
                <a href="{{ route('admin.history.index') }}"
                   style="font-size:12px;color:#2563eb;text-decoration:none;font-weight:600">
                    Ver todas →
                </a>
            </div>
            @if($recentConversions->isEmpty())
            <div style="padding:40px;text-align:center;color:#9ca3af;font-size:13px">Sin conversiones aún.</div>
            @else
            <table class="rtable">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Conversión</th>
                        <th>Rol</th>
                        <th>Estado</th>
                        <th>Fecha</th>
                    </tr>
                </thead>
                <tbody>
                @foreach($recentConversions as $conv)
                <tr style="cursor:pointer" onclick="location.href='{{ route('admin.history.show', $conv) }}'">
                    <td style="color:#9ca3af;font-size:11px;font-family:monospace">#{{ $conv->id }}</td>
                    <td>
                        <span style="font-weight:600;font-size:13px;color:#111827">
                            {{ $conv->vendor_label }} → EXOS
                        </span>
                        <span style="display:block;font-size:11px;color:#9ca3af">
                            {{ Str::limit($conv->result_config, 45) }}
                        </span>
                    </td>
                    <td><span class="badge badge-role">{{ $conv->role_label }}</span></td>
                    <td>
                        @if($conv->validated)
                            <span class="badge badge-rag">✓ RAG</span>
                        @else
                            <span class="badge badge-pending">Pendiente</span>
                        @endif
                    </td>
                    <td style="font-size:12px;color:#6b7280;white-space:nowrap">
                        {{ $conv->created_at->format('d/m/Y') }}<br>
                        <span style="color:#9ca3af">{{ $conv->created_at->format('H:i') }}</span>
                    </td>
                </tr>
                @endforeach
                </tbody>
            </table>
            @endif
        </div>

        {{-- Panel derecho: Accesos rápidos + Info RAG ───────────────────── --}}
        <div style="display:flex;flex-direction:column;gap:16px">

            {{-- Accesos rápidos ──────────────────────────────────────── --}}
            <div class="panel">
                <div class="panel-head">
                    <span class="panel-title"><i class="ri-grid-line" style="color:#7c3aed"></i> Accesos rápidos</span>
                </div>
                <div class="panel-body">
                    <div class="shortcut-grid">
                        <a href="{{ route('admin.home') }}" class="shortcut-card">
                            <span class="shortcut-icon">⚡</span>
                            Nueva conversión
                        </a>
                        <a href="{{ route('admin.history.index') }}?validated=0" class="shortcut-card">
                            <span class="shortcut-icon">⏳</span>
                            Pendientes RAG
                            @if($pendingApproval > 0)
                            <span style="background:#fef3c7;color:#92400e;font-size:10px;font-weight:700;
                                         padding:1px 7px;border-radius:99px">{{ $pendingApproval }}</span>
                            @endif
                        </a>
                        <a href="{{ route('admin.reference.index') }}" class="shortcut-card">
                            <span class="shortcut-icon">📚</span>
                            Biblioteca RAG
                        </a>
                        <a href="{{ route('admin.command-dictionary.index') }}" class="shortcut-card">
                            <span class="shortcut-icon">📖</span>
                            Diccionario
                        </a>
                    </div>
                </div>
            </div>

            {{-- Métricas del diccionario ──────────────────────────────── --}}
            <div class="panel">
                <div class="panel-head">
                    <span class="panel-title"><i class="ri-terminal-box-line" style="color:#d97706"></i> Diccionario de comandos</span>
                    <a href="{{ route('admin.command-dictionary.index') }}"
                       style="font-size:12px;color:#d97706;text-decoration:none;font-weight:600">Gestionar →</a>
                </div>
                <div class="panel-body">
                    <div style="display:flex;gap:0;text-align:center;margin-bottom:14px">
                        <div style="flex:1;border-right:1px solid #f3f4f6">
                            <div style="font-size:24px;font-weight:800;color:#111827">{{ $totalCommands }}</div>
                            <div style="font-size:11px;color:#9ca3af">total entradas</div>
                        </div>
                        <div style="flex:1">
                            <div style="font-size:24px;font-weight:800;color:#16a34a">{{ $activeCommands }}</div>
                            <div style="font-size:11px;color:#9ca3af">activas</div>
                        </div>
                    </div>

                    <div class="prog-wrap">
                        <div class="prog-bar"
                             style="width:{{ $totalCommands > 0 ? round(($activeCommands/$totalCommands)*100) : 0 }}%;background:#16a34a">
                        </div>
                    </div>
                    <div style="font-size:11px;color:#9ca3af;text-align:right">
                        {{ $totalCommands > 0 ? round(($activeCommands/$totalCommands)*100) : 0 }}% activas
                    </div>

                    @if($commandsByVendor->isNotEmpty())
                    <div style="margin-top:12px;display:flex;flex-wrap:wrap;gap:6px">
                        @foreach($commandsByVendor as $c)
                        <span style="background:#fef3c7;color:#92400e;font-size:11px;font-weight:600;
                                     padding:2px 8px;border-radius:99px">
                            {{ $vendorLabels[$c->vendor] ?? $c->vendor }}: {{ $c->total }}
                        </span>
                        @endforeach
                    </div>
                    @endif
                </div>
            </div>

        </div>

    </div>

</div>
@endsection

@section('scripts')
<script>
// Consultar estado del proveedor IA
fetch('{{ route("admin.provider.status") }}')
    .then(r => r.json())
    .then(d => {
        const internet  = d.internet ?? false;
        const provider  = d.provider ?? 'unknown';
        const model     = d.model ?? '';

        // Internet dot
        const dotI = document.getElementById('dot-internet');
        const lblI = document.getElementById('lbl-internet');
        dotI.className = 'status-dot ' + (internet ? 'dot-green' : 'dot-red');
        lblI.textContent = internet ? 'Disponible' : 'Sin conexión';

        // Provider dot
        const dotP = document.getElementById('dot-provider');
        const lblP = document.getElementById('lbl-provider');
        const badge = document.getElementById('provider-badge');
        if (provider === 'anthropic') {
            dotP.className = 'status-dot dot-green';
            lblP.textContent = 'Anthropic Claude';
            badge.textContent = '☁ Online';
            badge.className = 'badge badge-rag';
        } else if (provider === 'ollama') {
            dotP.className = 'status-dot dot-yellow';
            lblP.textContent = 'Ollama local';
            badge.textContent = '⬡ Offline';
            badge.className = 'badge';
            badge.style.background = '#fef3c7';
            badge.style.color = '#92400e';
        } else {
            dotP.className = 'status-dot dot-gray';
            lblP.textContent = 'No disponible';
            badge.textContent = '— Sin proveedor';
            badge.className = 'badge';
            badge.style.background = '#f3f4f6';
            badge.style.color = '#6b7280';
        }
    })
    .catch(() => {
        document.getElementById('dot-internet').className  = 'status-dot dot-gray';
        document.getElementById('lbl-internet').textContent = 'Error al verificar';
    });
</script>
@endsection
