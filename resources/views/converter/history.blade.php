@extends('layouts.admin')
@section('title', 'Historial de Conversiones')

@push('styles')
<style>
/* ── Tabla historial ── */
.hist-wrap {
    padding: 24px;
    width: 100%;
    box-sizing: border-box;
}
.hist-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    margin-bottom: 20px;
    flex-wrap: wrap;
    gap: 10px;
}
.hist-title {
    font-size: 20px;
    font-weight: 700;
    color: #111827;
}
.hist-subtitle {
    font-size: 13px;
    color: #9ca3af;
    margin-top: 2px;
}

/* Filtros */
.hist-filters {
    display: flex;
    gap: 8px;
    flex-wrap: wrap;
    margin-bottom: 16px;
    align-items: center;
}
.hist-filter-select {
    font-size: 13px;
    padding: 6px 10px;
    border-radius: 7px;
    border: 1px solid #d1d5db;
    background: #fff;
    color: #374151;
    cursor: pointer;
}
.hist-filter-select:focus { outline: none; border-color: #2563eb; }
.hist-filter-label {
    font-size: 12px;
    color: #6b7280;
    margin-right: 2px;
}

/* Tabla */
.hist-table-wrap {
    background: #fff;
    border: 1px solid #e5e7eb;
    border-radius: 10px;
    overflow: hidden;
}
.hist-table {
    width: 100%;
    border-collapse: collapse;
    font-size: 13px;
}
.hist-table thead th {
    background: #f9fafb;
    padding: 10px 14px;
    text-align: left;
    font-size: 11px;
    font-weight: 700;
    color: #6b7280;
    text-transform: uppercase;
    letter-spacing: .04em;
    border-bottom: 1px solid #e5e7eb;
    white-space: nowrap;
}
.hist-table tbody tr {
    border-bottom: 1px solid #f3f4f6;
    transition: background .1s;
}
.hist-table tbody tr:last-child { border-bottom: none; }
.hist-table tbody tr:hover { background: #f8faff; }
.hist-table td {
    padding: 12px 14px;
    vertical-align: middle;
    color: #374151;
}

/* Columnas específicas */
.td-id    { font-size: 11px; color: #9ca3af; font-family: monospace; }
.td-fecha { font-size: 12px; color: #6b7280; white-space: nowrap; }
.td-conv  { font-weight: 600; color: #111827; }
.td-conv small { display: block; font-size: 11px; color: #9ca3af; font-weight: 400; margin-top: 2px;
                 max-width: 280px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }

/* Badges */
.badge {
    display: inline-flex; align-items: center; gap: 3px;
    padding: 2px 8px; border-radius: 99px; font-size: 11px; font-weight: 600;
    white-space: nowrap;
}
.badge-role     { background: #dbeafe; color: #1e40af; }
.badge-provider { background: #ede9fe; color: #5b21b6; }
.badge-rag      { background: #d1fae5; color: #065f46; }
.badge-pending  { background: #f3f4f6; color: #6b7280; }

/* Botón acción */
.btn-detail {
    display: inline-flex; align-items: center; gap: 5px;
    padding: 5px 12px; border-radius: 7px;
    font-size: 12px; font-weight: 600;
    background: #eff6ff; color: #1d4ed8;
    border: 1px solid #93c5fd;
    text-decoration: none;
    transition: background .12s;
    white-space: nowrap;
}
.btn-detail:hover { background: #dbeafe; }

/* Paginación */
.hist-pag {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 12px 16px;
    border-top: 1px solid #e5e7eb;
    background: #f9fafb;
    font-size: 12px;
    color: #6b7280;
}
.hist-pag nav { display: flex; gap: 4px; }
.hist-pag nav a, .hist-pag nav span {
    display: inline-flex; align-items: center; justify-content: center;
    min-width: 30px; height: 30px; padding: 0 6px;
    border-radius: 6px; font-size: 12px;
    border: 1px solid #e5e7eb; text-decoration: none; color: #374151;
    background: #fff;
}
.hist-pag nav span[aria-current] { background: #2563eb; color: #fff; border-color: #2563eb; }
.hist-pag nav a:hover { background: #eff6ff; border-color: #93c5fd; }

/* Estado vacío */
.hist-empty {
    padding: 64px 24px;
    text-align: center;
    color: #9ca3af;
}
.hist-empty svg { display: block; margin: 0 auto 16px; }
</style>
@endpush

@section('content')
<div class="hist-wrap">

    {{-- ── Encabezado ── --}}
    <div class="hist-header">
        <div>
            <div class="hist-title">Historial de Conversiones</div>
            <div class="hist-subtitle">{{ $conversions->total() }} conversión(es) registradas</div>
        </div>
        <a href="{{ route('admin.home') }}"
           style="display:inline-flex;align-items:center;gap:6px;padding:7px 16px;border-radius:8px;
                  background:#1a6b4a;color:#fff;font-size:13px;font-weight:600;text-decoration:none">
            + Nueva conversión
        </a>
    </div>

    {{-- ── Filtros ── --}}
    <form method="GET" action="{{ route('admin.history.index') }}" class="hist-filters" id="filter-form">
        <span class="hist-filter-label">Filtrar:</span>

        <select name="vendor" class="hist-filter-select" onchange="this.form.submit()">
            <option value="">Todos los vendors</option>
            <option value="cisco-ios"    {{ request('vendor') === 'cisco-ios'    ? 'selected' : '' }}>Cisco IOS / IOS-XE</option>
            <option value="cisco-nxos"   {{ request('vendor') === 'cisco-nxos'   ? 'selected' : '' }}>Cisco NX-OS</option>
            <option value="huawei-vrp"   {{ request('vendor') === 'huawei-vrp'   ? 'selected' : '' }}>Huawei VRP</option>
            <option value="extreme-exos" {{ request('vendor') === 'extreme-exos' ? 'selected' : '' }}>Extreme EXOS</option>
            <option value="aruba-oscx"   {{ request('vendor') === 'aruba-oscx'   ? 'selected' : '' }}>Aruba OS-CX</option>
        </select>

        <select name="role" class="hist-filter-select" onchange="this.form.submit()">
            <option value="">Todos los roles</option>
            <option value="access"         {{ request('role') === 'access'         ? 'selected' : '' }}>Acceso</option>
            <option value="distribution"   {{ request('role') === 'distribution'   ? 'selected' : '' }}>Distribución</option>
            <option value="core"           {{ request('role') === 'core'           ? 'selected' : '' }}>Core</option>
            <option value="stack"          {{ request('role') === 'stack'          ? 'selected' : '' }}>Stack</option>
            <option value="collapsed-core" {{ request('role') === 'collapsed-core' ? 'selected' : '' }}>Core colapsado</option>
        </select>

        <select name="validated" class="hist-filter-select" onchange="this.form.submit()">
            <option value="">Todos los estados</option>
            <option value="1" {{ request('validated') === '1' ? 'selected' : '' }}>✓ Aprobadas RAG</option>
            <option value="0" {{ request('validated') === '0' ? 'selected' : '' }}>Sin aprobar</option>
        </select>

        @if(request()->hasAny(['vendor','role','validated']))
        <a href="{{ route('admin.history.index') }}"
           style="font-size:12px;color:#ef4444;text-decoration:none;padding:4px 8px;border-radius:6px;border:1px solid #fca5a5;background:#fef2f2">
            ✕ Limpiar filtros
        </a>
        @endif
    </form>

    {{-- ── Tabla ── --}}
    <div class="hist-table-wrap">
        @if($conversions->isEmpty())
        <div class="hist-empty">
            <svg width="48" height="48" fill="none" stroke="#d1d5db" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"
                      d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414A1 1 0 0119 9.414V19a2 2 0 01-2 2z"/>
            </svg>
            <p style="font-size:15px;font-weight:600;color:#374151;margin-bottom:6px">No hay conversiones todavía</p>
            <p style="font-size:13px;margin-bottom:16px">Realiza tu primera conversión desde el convertidor.</p>
            <a href="{{ route('admin.home') }}"
               style="display:inline-flex;align-items:center;gap:5px;padding:8px 18px;border-radius:8px;
                      background:#1a6b4a;color:#fff;font-size:13px;font-weight:600;text-decoration:none">
                Ir al convertidor →
            </a>
        </div>
        @else
        <table class="hist-table">
            <thead>
                <tr>
                    <th>#</th>
                    <th>Fecha</th>
                    <th>Conversión</th>
                    <th>Rol</th>
                    <th>Proveedor</th>
                    <th>Estado RAG</th>
                    <th style="text-align:right">Acciones</th>
                </tr>
            </thead>
            <tbody>
            @foreach($conversions as $conv)
                <tr>
                    <td class="td-id">#{{ $conv->id }}</td>

                    <td class="td-fecha">
                        {{ $conv->created_at->format('d/m/Y') }}<br>
                        <span style="color:#9ca3af">{{ $conv->created_at->format('H:i') }}</span>
                    </td>

                    <td class="td-conv">
                        {{ $conv->vendor_label }} → Extreme EXOS
                        <small>{{ Str::limit($conv->result_config, 70) }}</small>
                    </td>

                    <td>
                        <span class="badge badge-role">{{ $conv->role_label }}</span>
                    </td>

                    <td>
                        <span class="badge badge-provider">{{ $conv->provider_used }}</span>
                        <span style="display:block;font-size:10px;color:#9ca3af;margin-top:3px">
                            {{ Str::limit($conv->model_used, 22) }}
                        </span>
                    </td>

                    <td>
                        @if($conv->validated)
                            <span class="badge badge-rag">✓ Aprobada RAG</span>
                        @else
                            <span class="badge badge-pending">Pendiente</span>
                        @endif
                    </td>

                    <td style="text-align:right">
                        <a href="{{ route('admin.history.show', $conv) }}" class="btn-detail">
                            Ver detalle →
                        </a>
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>

        {{-- Paginación --}}
        @if($conversions->hasPages())
        <div class="hist-pag">
            <span>
                Mostrando {{ $conversions->firstItem() }}–{{ $conversions->lastItem() }}
                de {{ $conversions->total() }} conversiones
            </span>
            <nav>
                {{ $conversions->appends(request()->query())->links('pagination::simple-tailwind') }}
            </nav>
        </div>
        @endif

        @endif
    </div>

</div>
@endsection
