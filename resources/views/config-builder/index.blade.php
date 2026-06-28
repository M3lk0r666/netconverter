@extends('layouts.admin')
@section('title', 'Configuraciones Generadas')

@section('content')
<style>
.cb-wrap { max-width:1100px; margin:0 auto; padding:0 16px 40px; }
.cb-table { width:100%; border-collapse:collapse; font-size:13px; }
.cb-table th { background:#f9fafb; padding:10px 14px; text-align:left; font-size:11px;
               font-weight:700; color:#6b7280; text-transform:uppercase; letter-spacing:.05em;
               border-bottom:1px solid #e5e7eb; white-space:nowrap; }
.cb-table td { padding:10px 14px; border-bottom:1px solid #f3f4f6; vertical-align:middle; }
.cb-table tr:hover td { background:#f9fafb; }
.badge { display:inline-block; font-size:11px; font-weight:700; padding:2px 8px; border-radius:99px; }
.badge-rag  { background:#d1fae5; color:#065f46; }
.badge-pend { background:#fef3c7; color:#92400e; }
.badge-exos { background:#eff6ff; color:#1d4ed8; }
.btn-ver { display:inline-flex; align-items:center; gap:4px; padding:5px 12px;
           border-radius:6px; background:#eff6ff; color:#1d4ed8; border:1px solid #93c5fd;
           font-size:12px; font-weight:600; text-decoration:none; white-space:nowrap; }
.risk-low  { color:#16a34a; font-weight:700; }
.risk-med  { color:#d97706; font-weight:700; }
.risk-high { color:#dc2626; font-weight:700; }
.filter-bar { display:flex; gap:8px; flex-wrap:wrap; align-items:center; margin-bottom:16px; }
.filter-bar select, .filter-bar input {
    border:1px solid #d1d5db; border-radius:7px; padding:6px 10px; font-size:13px; }
</style>

<div class="cb-wrap">

    {{-- Cabecera ── --}}
    <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:12px;margin-bottom:20px">
        <div>
            <h1 style="font-size:20px;font-weight:800;color:#111827;margin:0">Configuraciones Generadas</h1>
            <p style="font-size:13px;color:#6b7280;margin:3px 0 0">
                Configuraciones EXOS creadas desde cero mediante el formulario.
            </p>
        </div>
        <a href="{{ route('admin.config-builder.create') }}"
            style="display:inline-flex;align-items:center;gap:6px;padding:9px 20px;
                   border-radius:8px;background:#2563eb;color:#fff;font-size:13px;font-weight:700;text-decoration:none">
            + Nueva Configuración
        </a>
    </div>

    @if(session('success'))
    <div style="background:#d1fae5;border:1px solid #6ee7b7;border-radius:8px;padding:10px 16px;margin-bottom:16px;font-size:13px;color:#065f46">
        {{ session('success') }}
    </div>
    @endif

    {{-- Filtros ── --}}
    <form method="GET" class="filter-bar">
        <select name="validated" onchange="this.form.submit()">
            <option value="" {{ !request('validated') ? 'selected' : '' }}>Todas</option>
            <option value="1" {{ request('validated') === '1' ? 'selected' : '' }}>✓ Aprobadas RAG</option>
            <option value="0" {{ request('validated') === '0' ? 'selected' : '' }}>⏳ Pendientes</option>
        </select>
        @if(request('validated') !== null)
        <a href="{{ route('admin.config-builder.index') }}"
            style="font-size:12px;color:#6b7280;text-decoration:none;padding:6px 10px;border:1px solid #d1d5db;border-radius:7px">
            Limpiar filtro
        </a>
        @endif
    </form>

    {{-- Tabla ── --}}
    @if($configs->isEmpty())
    <div style="text-align:center;padding:60px 20px;background:#f9fafb;border:1px dashed #d1d5db;border-radius:10px">
        <div style="font-size:36px;margin-bottom:12px">📋</div>
        <p style="color:#6b7280;font-size:14px;margin:0">No hay configuraciones generadas aún.</p>
        <a href="{{ route('admin.config-builder.create') }}"
            style="display:inline-block;margin-top:16px;padding:9px 22px;background:#2563eb;color:#fff;border-radius:8px;font-size:13px;font-weight:700;text-decoration:none">
            Crear primera configuración
        </a>
    </div>
    @else

    <div style="background:#fff;border:1px solid #e5e7eb;border-radius:10px;overflow:hidden">
        <table class="cb-table">
            <thead>
                <tr>
                    <th style="width:40px">#</th>
                    <th>Nombre / SysName</th>
                    <th>Vendor</th>
                    <th>VLANs</th>
                    <th>Auditoría</th>
                    <th>Estado RAG</th>
                    <th>Fecha</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @foreach($configs as $cfg)
                @php
                    $report   = $cfg->audit_report ?? [];
                    $risk     = $report['risk_level'] ?? null;
                    $equiv    = $report['equivalence_percent'] ?? null;
                    $riskCls  = match($risk) { 'low'=>'risk-low','medium'=>'risk-med','high','critical'=>'risk-high', default=>'' };
                @endphp
                <tr>
                    <td style="color:#9ca3af">{{ $cfg->id }}</td>
                    <td>
                        <div style="font-weight:700;color:#111827">{{ $cfg->name }}</div>
                        <div style="font-size:11px;color:#6b7280">{{ $cfg->sysname }}</div>
                    </td>
                    <td>
                        <span class="badge badge-exos">{{ $cfg->target_vendor_label }}</span>
                    </td>
                    <td style="text-align:center;font-weight:600;color:#374151">
                        {{ $cfg->vlan_count }}
                    </td>
                    <td>
                        @if($equiv !== null)
                        <span class="{{ $riskCls }}">{{ $equiv }}%</span>
                        <span style="font-size:11px;color:#9ca3af;margin-left:4px">{{ strtoupper($risk ?? '') }}</span>
                        @else
                        <span style="color:#9ca3af;font-size:12px">—</span>
                        @endif
                    </td>
                    <td>
                        @if($cfg->validated)
                        <span class="badge badge-rag">✓ Aprobada</span>
                        @else
                        <span class="badge badge-pend">⏳ Pendiente</span>
                        @endif
                    </td>
                    <td style="color:#6b7280;white-space:nowrap;font-size:12px">
                        {{ $cfg->created_at->format('d/m/Y H:i') }}
                    </td>
                    <td>
                        <a href="{{ route('admin.config-builder.show', $cfg) }}" class="btn-ver">
                            Ver detalle →
                        </a>
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    {{-- Paginación ── --}}
    @if($configs->hasPages())
    <div style="display:flex;align-items:center;justify-content:space-between;margin-top:16px;font-size:13px">
        <span style="color:#6b7280">
            Mostrando {{ $configs->firstItem() }}–{{ $configs->lastItem() }} de {{ $configs->total() }} configuraciones
        </span>
        <div style="display:flex;gap:4px">
            @if($configs->onFirstPage())
            <span style="padding:6px 12px;border-radius:6px;background:#f3f4f6;color:#9ca3af;font-size:12px">← Anterior</span>
            @else
            <a href="{{ $configs->previousPageUrl() }}"
                style="padding:6px 12px;border-radius:6px;border:1px solid #d1d5db;color:#374151;font-size:12px;text-decoration:none">
                ← Anterior
            </a>
            @endif

            @if($configs->hasMorePages())
            <a href="{{ $configs->nextPageUrl() }}"
                style="padding:6px 12px;border-radius:6px;border:1px solid #d1d5db;color:#374151;font-size:12px;text-decoration:none">
                Siguiente →
            </a>
            @else
            <span style="padding:6px 12px;border-radius:6px;background:#f3f4f6;color:#9ca3af;font-size:12px">Siguiente →</span>
            @endif
        </div>
    </div>
    @endif

    @endif

</div>
@endsection
