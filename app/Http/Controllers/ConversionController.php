<?php

namespace App\Http\Controllers;

use App\Enums\VendorSlug;
use App\Models\Conversion;
use App\Parsers\ParserFactory;
use App\Services\Audit\MigrationAuditor;
use App\Services\ConfigCleanerService;
use App\Services\ConnectivityService;
use App\Services\ConversionService;
use Illuminate\Http\Request;

class ConversionController extends Controller
{
    public function __construct(
        protected ConversionService    $conversionService,
        protected ConnectivityService  $connectivityService,
        protected ConfigCleanerService $cleanerService,
        protected MigrationAuditor     $auditor,
    ) {}

    /**
     * Vista principal de la app.
     */
    public function index()
    {
        $provider = $this->connectivityService->resolveProvider();
        $recent   = Conversion::latest()->take(10)->get();

        return view('converter.index', compact('provider', 'recent'));
    }

    /**
     * Endpoint AJAX — recibe config, devuelve JSON con resultado EXOS.
     */
    public function convert(Request $request)
    {
        $request->validate([
            'config'                  => 'required|string|min:10|max:512000',
            'vendor'                  => 'required|in:' . implode(',', VendorSlug::values()),
            'role'                    => 'required|in:access,core,distribution,stack,collapsed-core',
            'extra_notes'             => 'nullable|string|max:1000',
            'context.equipment_type'  => 'nullable|in:standalone,stack,distribution,core,border',
            'context.features'        => 'nullable|array',
            'context.features.*'      => 'nullable|string',
            'context.stack_size'      => 'nullable|integer|min:2|max:8',
            'context.target_version'  => 'nullable|string|max:20',
        ]);

        // Construir array de contexto desde el wizard
        $context = array_filter([
            'equipment_type' => $request->input('context.equipment_type', 'standalone'),
            'features'       => array_filter((array) $request->input('context.features', [])),
            'stack_size'     => $request->input('context.stack_size'),
            'target_version' => $request->input('context.target_version'),
        ]);

        try {
            $output = $this->conversionService->convert(
                sourceConfig: $request->input('config'),
                vendor:       $request->input('vendor'),
                role:         $request->input('role'),
                extraNotes:   (string) $request->input('extra_notes', ''),
                context:      $context,
            );

            // Guardar en historial
            $conversion = Conversion::create([
                'vendor'             => $request->input('vendor'),
                'vendor_slug'        => $output['vendor_slug'] ?? $request->input('vendor'),
                'role'               => $request->input('role'),
                'source_config'      => $request->input('config'),
                'result_config'      => $output['result'],
                'intermediate_model' => $output['intermediate_model'] ?? null,
                'features_detected'  => $output['features_detected'] ?? null,
                'notes'              => $output['notes'],
                'provider_used'      => $output['provider'],
                'model_used'         => $output['model'],
                // Reporte de auditoría generado automáticamente en el pipeline
                'audit_report'       => $output['audit_report'] ?? null,
                'audit_text'         => $output['audit_text']   ?? null,
                'audited_at'         => isset($output['audit_report']) ? now() : null,
            ]);

            return response()->json([
                'success'    => true,
                'result'     => $output['result'],
                'notes'      => $output['notes'],
                'provider'   => $output['provider'],
                'model'      => $output['model'],
                'history_id' => $conversion->id,
            ]);

        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Endpoint para verificar en tiempo real qué proveedor está activo.
     */
    public function providerStatus()
    {
        $provider = $this->connectivityService->resolveProvider();

        return response()->json([
            'provider' => $provider,
            'online'   => $provider === 'anthropic',
            'manual'   => session()->has('provider_override'),
        ]);
    }

    /**
     * Endpoint AJAX — limpia/depura una configuración antes de convertir.
     */
    public function clean(Request $request)
    {
        $request->validate(['config' => 'required|string|min:10']);

        $result = $this->cleanerService->clean($request->input('config'));
        $report = $this->cleanerService->buildReport($result['summary']);

        return response()->json([
            'success' => true,
            'config'  => $result['config'],
            'summary' => $result['summary'],
            'report'  => $report,
        ]);
    }

    /**
     * Lista paginada de todas las conversiones (historial completo).
     */
    public function historyIndex(Request $request)
    {
        $q = Conversion::latest();

        if ($request->filled('vendor')) {
            $q->where('vendor', $request->vendor);
        }
        if ($request->filled('role')) {
            $q->where('role', $request->role);
        }
        if ($request->filled('validated')) {
            $q->where('validated', $request->validated === '1');
        }

        $conversions = $q->paginate(20)->withQueryString();

        return view('converter.history', compact('conversions'));
    }

    /**
     * Devuelve los datos de una conversión como JSON (para el panel AJAX).
     */
    public function detail(Conversion $conversion)
    {
        return response()->json([
            'id'                 => $conversion->id,
            'vendor_label'       => $conversion->vendor_label,
            'role_label'         => $conversion->role_label,
            'vendor'             => $conversion->vendor,
            'vendor_slug'        => $conversion->vendor_slug,
            'role'               => $conversion->role,
            'source_config'      => $conversion->source_config,
            'result_config'      => $conversion->result_config,
            'intermediate_model' => $conversion->intermediate_model,
            'features_detected'  => $conversion->features_detected,
            'notes'              => $conversion->notes,
            'validation_notes'   => $conversion->validation_notes,
            'provider_used'      => $conversion->provider_used,
            'model_used'         => $conversion->model_used,
            'validated'          => $conversion->validated,
            'created_at'         => $conversion->created_at->format('d/m/Y H:i'),
            'show_url'           => route('admin.history.show', $conversion),
            'update_result_url'  => route('admin.conversions.update-result', $conversion),
            'validate_url'       => route('admin.conversions.toggle-validation', $conversion),
            'ref_store_url'      => route('admin.reference.store'),
        ]);
    }

    /**
     * Ver detalle de una conversión del historial.
     */
    public function show(Conversion $conversion)
    {
        return view('converter.show', compact('conversion'));
    }

    /**
     * Actualiza solo el result_config de una conversión (edición post-generación).
     */
    public function updateResult(Request $request, Conversion $conversion)
    {
        $request->validate([
            'result_config' => 'required|string|min:5',
        ]);

        $conversion->update(['result_config' => $request->input('result_config')]);

        return response()->json(['success' => true, 'message' => 'Configuración actualizada.']);
    }

    /**
     * Marca / desmarca una conversión como validada (aprobada para RAG).
     */
    public function toggleValidation(Request $request, Conversion $conversion)
    {
        $request->validate([
            'validation_notes' => 'nullable|string|max:2000',
        ]);

        $conversion->update([
            'validated'        => !$conversion->validated,
            'validation_notes' => $request->input('validation_notes', $conversion->validation_notes),
        ]);

        $state = $conversion->validated ? 'aprobada' : 'desaprobada';
        return back()->with('success', "Conversión {$state} como referencia RAG.");
    }

    /**
     * Guarda en sesión la preferencia de proveedor seleccionada manualmente.
     * Acepta: 'anthropic', 'ollama', o 'auto' (borra la preferencia manual).
     */
    public function setProvider(Request $request)
    {
        $provider = $request->input('provider');

        if ($provider === 'auto') {
            session()->forget('provider_override');
        } elseif (in_array($provider, ['anthropic', 'ollama'], true)) {
            session(['provider_override' => $provider]);
        }

        $resolved = $this->connectivityService->resolveProvider();

        return response()->json([
            'provider' => $resolved,
            'online'   => $resolved === 'anthropic',
            'manual'   => session()->has('provider_override'),
        ]);
    }

    /**
     * Re-ejecuta la auditoría sobre una conversión existente y actualiza el resultado.
     * Útil cuando se editó manualmente la config EXOS después de la conversión original.
     */
    public function reAudit(Conversion $conversion)
    {
        try {
            $networkDevice = ParserFactory::parse($conversion->source_config);

            $auditReport = $this->auditor->audit(
                source:            $networkDevice,
                destinationConfig: $conversion->result_config,
                targetVendor:      'extreme-exos',
                sourceVendor:      $conversion->vendor_slug ?? $conversion->vendor,
            );

            $conversion->update([
                'audit_report' => $auditReport->toArray(),
                'audit_text'   => $auditReport->toTextReport(),
                'audited_at'   => now(),
            ]);

            return response()->json([
                'success'      => true,
                'audit_report' => $auditReport->toArray(),
                'audited_at'   => now()->format('d/m/Y H:i'),
            ]);

        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error al ejecutar auditoría: ' . $e->getMessage(),
            ], 500);
        }
    }
}
