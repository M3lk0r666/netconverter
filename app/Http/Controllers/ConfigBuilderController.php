<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\GeneratedConfig;
use App\Models\ReferenceConfig;
use App\Parsers\ParserFactory;
use App\Services\Audit\MigrationAuditor;
use App\Services\ConfigBuilder\ConfigBuilderService;
use App\Services\ConfigBuilder\FormDataToNetworkDevice;
use App\Services\ConnectivityService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class ConfigBuilderController extends Controller
{
    public function __construct(
        protected ConfigBuilderService   $builderService,
        protected FormDataToNetworkDevice $mapper,
        protected MigrationAuditor        $auditor,
        protected ConnectivityService     $connectivity,
    ) {}

    // ─── Listado ──────────────────────────────────────────────────

    public function index(Request $request)
    {
        $q = GeneratedConfig::latest();

        if ($request->filled('validated')) {
            $q->where('validated', (bool) $request->input('validated'));
        }

        $configs = $q->paginate(20)->withQueryString();

        return view('config-builder.index', compact('configs'));
    }

    // ─── Formulario ───────────────────────────────────────────────

    public function create()
    {
        $provider = $this->connectivity->resolveProvider();
        return view('config-builder.create', compact('provider'));
    }

    // ─── Generar + Guardar ────────────────────────────────────────

    public function store(Request $request)
    {
        $request->validate([
            'name'                        => 'required|string|max:120',
            'system.sysname'              => 'required|string|max:64',
            'system.syslocation'          => 'nullable|string|max:120',
            'system.port_count'           => 'nullable|integer|min:1|max:512',
            'vlans'                       => 'nullable|array',
            'vlans.*.name'                => 'required_with:vlans|string|max:32',
            'vlans.*.tag'                 => 'required_with:vlans|integer|min:1|max:4094',
            'port_assignments'            => 'nullable|array',
            'port_assignments.*.vlan'     => 'required_with:port_assignments|string',
            'port_assignments.*.ports'    => 'required_with:port_assignments|string|max:512',
            'port_assignments.*.mode'     => 'required_with:port_assignments|in:tagged,untagged',
            'routing.default_gateway'     => 'nullable|ip',
            'services.syslog_server'      => 'nullable|ip',
            'services.ntp_primary'        => 'nullable|ip',
            'services.ntp_secondary'      => 'nullable|ip',
            'extra_config'                => 'nullable|string|max:20000',
        ]);

        $formData = $this->normalizeFormData($request);

        try {
            $output = $this->builderService->generate($formData);
        } catch (\Throwable $e) {
            return back()
                ->withInput()
                ->withErrors(['llm' => 'Error al generar la configuración: ' . $e->getMessage()]);
        }

        // Auditoría automática
        $auditReport = null;
        $auditText   = null;
        $auditedAt   = null;

        try {
            $networkDevice = $this->mapper->map($formData);
            $report = $this->auditor->audit(
                source:            $networkDevice,
                destinationConfig: $output['result'],
                targetVendor:      'extreme-exos',
                sourceVendor:      'extreme-exos',
            );
            $auditReport = $report->toArray();
            $auditText   = $report->toTextReport();
            $auditedAt   = now();
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('ConfigBuilder audit failed', ['error' => $e->getMessage()]);
        }

        $generated = GeneratedConfig::create([
            'name'          => $request->input('name'),
            'target_vendor' => 'extreme-exos',
            'form_data'     => $formData,
            'result_config' => $output['result'],
            'notes'         => $output['notes'],
            'audit_report'  => $auditReport,
            'audit_text'    => $auditText,
            'audited_at'    => $auditedAt,
            'provider_used' => $output['provider'],
            'model_used'    => $output['model'],
        ]);

        return redirect()
            ->route('admin.config-builder.show', $generated)
            ->with('success', 'Configuración generada correctamente.');
    }

    // ─── Detalle / Resultado ──────────────────────────────────────

    public function show(GeneratedConfig $generatedConfig)
    {
        return view('config-builder.show', compact('generatedConfig'));
    }

    // ─── Editar resultado ─────────────────────────────────────────

    public function updateResult(Request $request, GeneratedConfig $generatedConfig)
    {
        $request->validate(['result_config' => 'required|string|min:5']);
        $generatedConfig->update(['result_config' => $request->input('result_config')]);
        return response()->json(['success' => true]);
    }

    // ─── Re-auditar ───────────────────────────────────────────────

    public function reAudit(GeneratedConfig $generatedConfig)
    {
        try {
            $networkDevice = $this->mapper->map($generatedConfig->form_data);
            $report = $this->auditor->audit(
                source:            $networkDevice,
                destinationConfig: $generatedConfig->result_config,
                targetVendor:      'extreme-exos',
                sourceVendor:      'extreme-exos',
            );

            $generatedConfig->update([
                'audit_report' => $report->toArray(),
                'audit_text'   => $report->toTextReport(),
                'audited_at'   => now(),
            ]);

            return response()->json([
                'success'    => true,
                'audited_at' => now()->format('d/m/Y H:i'),
            ]);
        } catch (\Throwable $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }
    }

    // ─── Aprobar / desaprobar como RAG ───────────────────────────

    public function toggleValidation(Request $request, GeneratedConfig $generatedConfig)
    {
        $request->validate(['validation_notes' => 'nullable|string|max:2000']);

        $generatedConfig->update([
            'validated'        => !$generatedConfig->validated,
            'validation_notes' => $request->input('validation_notes', $generatedConfig->validation_notes),
        ]);

        $state = $generatedConfig->validated ? 'aprobada' : 'desaprobada';
        return back()->with('success', "Configuración {$state} como referencia RAG.");
    }

    // ─── Guardar como Referencia RAG ─────────────────────────────

    public function saveAsReference(Request $request, GeneratedConfig $generatedConfig)
    {
        $request->validate([
            'name'           => 'required|string|max:120',
            'vendor'         => 'required|string',
            'equipment_type' => 'nullable|string|max:32',
            'tags'           => 'nullable|string|max:255',
            'notes'          => 'nullable|string|max:500',
        ]);

        $formData = $generatedConfig->form_data;

        ReferenceConfig::create([
            'name'           => $request->input('name'),
            'vendor'         => $request->input('vendor', 'extreme-exos'),
            'equipment_type' => $request->input('equipment_type', $formData['system']['mode'] ?? 'standalone'),
            'tags'           => $request->input('tags', ''),
            'notes'          => $request->input('notes', "Generada desde ConfigBuilder — SysName: {$generatedConfig->sysname}"),
            'source_config'  => "# Generada desde ConfigBuilder\n# SysName: {$generatedConfig->sysname}",
            'target_config'  => $generatedConfig->result_config,
            'active'         => true,
        ]);

        return back()->with('success', 'Guardada en la Biblioteca de Referencias RAG.');
    }

    // ─── Helpers ──────────────────────────────────────────────────

    private function normalizeFormData(Request $request): array
    {
        return [
            'system' => [
                'sysname'     => $request->input('system.sysname', ''),
                'syslocation' => $request->input('system.syslocation', ''),
                'serial'      => $request->input('system.serial', ''),
                'port_count'  => (int) $request->input('system.port_count', 48),
                'mode'        => $request->input('system.mode', 'standalone'),
                'stack_count' => (int) $request->input('system.stack_count', 1),
            ],
            'vlans'            => $request->input('vlans', []),
            'port_assignments' => $request->input('port_assignments', []),
            'ports' => [
                'disabled'     => $request->input('ports.disabled', ''),
                'poe_disabled' => $request->input('ports.poe_disabled', ''),
                'descriptions' => $request->input('ports.descriptions', []),
            ],
            'routing' => [
                'default_gateway' => $request->input('routing.default_gateway', ''),
            ],
            'users'    => $request->input('users', []),
            'security' => [
                'ssh2'     => (bool) $request->input('security.ssh2',    true),
                'telnet'   => (bool) $request->input('security.telnet',  false),
                'web_http' => (bool) $request->input('security.web_http', false),
            ],
            'services' => [
                'syslog_server' => $request->input('services.syslog_server', ''),
                'ntp_primary'   => $request->input('services.ntp_primary',   ''),
                'ntp_secondary' => $request->input('services.ntp_secondary',  ''),
            ],
            'stp' => [
                'enabled' => (bool) $request->input('stp.enabled', false),
                'mode'    => $request->input('stp.mode', 'dot1d'),
            ],
            'snmp' => [
                'enabled'       => (bool) $request->input('snmp.enabled', false),
                'username'      => $request->input('snmp.username',      ''),
                'group'         => $request->input('snmp.group',         ''),
                'auth_password' => $request->input('snmp.auth_password', ''),
                'priv_password' => $request->input('snmp.priv_password', ''),
                'trap_host'     => $request->input('snmp.trap_host',     ''),
            ],
            'extra_config' => $request->input('extra_config', ''),
        ];
    }
}
