<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\ConversionRestriction;
use App\Models\ConversionRule;
use App\Models\Feature;
use App\Models\FeatureEquivalence;
use App\Models\Vendor;
use App\Models\VendorCommand;
use App\NetworkModel\NetworkDevice;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * DictionaryService — Servicio Central de Conocimiento de Conversión.
 *
 * Reemplaza ExosCommandDictionary (estático) con consultas dinámicas
 * a la base de datos de conocimiento (Sprint 1 + Sprint 3).
 *
 * Responsabilidades:
 *   1. Consultar feature_equivalences para el par origen→destino.
 *   2. Consultar vendor_commands para los comandos del destino.
 *   3. Consultar conversion_rules para las reglas aplicables.
 *   4. Consultar conversion_restrictions para advertencias.
 *   5. Construir el bloque de contexto para el prompt del LLM.
 *   6. Identificar features sin soporte en el destino.
 *
 * Pipeline de conversión (Sprint 3):
 *
 *   NetworkDevice (modelo intermedio)
 *        ↓
 *   DictionaryService::buildConversionContext()
 *        ↓
 *   [ equivalences + commands + rules + restrictions ]
 *        ↓
 *   DictionaryService::formatForPrompt()
 *        ↓
 *   ConversionService (inyecta en el prompt del LLM)
 */
class DictionaryService
{
    /**
     * TTL del cache de contexto (segundos).
     * Las reglas del diccionario cambian poco — 10 minutos es razonable.
     */
    private const CACHE_TTL = 600;

    // ─── API principal ────────────────────────────────────────────────

    /**
     * Construye el contexto completo de conocimiento para una conversión.
     *
     * @param  string       $sourceVendorSlug  Slug del vendor origen (ej: 'cisco-ios')
     * @param  string       $targetVendorSlug  Slug del vendor destino (ej: 'extreme-exos')
     * @param  string[]     $detectedFeatures  Features detectadas por el parser (slugs)
     * @param  NetworkDevice|null $device      Modelo intermedio del dispositivo (opcional)
     * @param  string|null  $targetOsVersion   Versión del OS destino (para filtrar restricciones)
     * @return array{
     *     equivalences: array,
     *     commands: array,
     *     rules: array,
     *     restrictions: array,
     *     unsupported: array,
     *     summary: array
     * }
     */
    public function buildConversionContext(
        string       $sourceVendorSlug,
        string       $targetVendorSlug,
        array        $detectedFeatures = [],
        ?NetworkDevice $device         = null,
        ?string      $targetOsVersion  = null
    ): array {
        $cacheKey = $this->cacheKey(
            $sourceVendorSlug,
            $targetVendorSlug,
            $detectedFeatures,
            $targetOsVersion
        );

        return Cache::remember($cacheKey, self::CACHE_TTL, function () use (
            $sourceVendorSlug,
            $targetVendorSlug,
            $detectedFeatures,
            $device,
            $targetOsVersion
        ): array {
            return $this->buildContext(
                $sourceVendorSlug,
                $targetVendorSlug,
                $detectedFeatures,
                $device,
                $targetOsVersion
            );
        });
    }

    /**
     * Formatea el contexto de conocimiento para incluir en el prompt del LLM.
     *
     * Genera un bloque de texto estructurado con:
     *   - Restricciones críticas (primero, para que el LLM las tenga presentes)
     *   - Reglas de conversión por feature
     *   - Equivalencias de funcionalidades
     *   - Comandos destino relevantes
     *   - Features sin soporte
     *
     * @param  array  $context  Output de buildConversionContext()
     * @return string  Texto para incluir en el prompt
     */
    public function formatForPrompt(array $context): string
    {
        $lines = [];

        $lines[] = '=== DICCIONARIO DE CONOCIMIENTO ===';
        $lines[] = '';

        // 1. Restricciones críticas (si las hay, van primero)
        $criticals = array_filter(
            $context['restrictions'] ?? [],
            fn ($r) => ($r['severity'] ?? '') === 'critical'
        );
        if (! empty($criticals)) {
            $lines[] = '🔴 RESTRICCIONES CRÍTICAS (requieren atención obligatoria):';
            foreach ($criticals as $r) {
                $lines[] = "  [{$r['type']}] {$r['title']}";
                $lines[] = "  → {$r['description']}";
                if (! empty($r['workaround'])) {
                    $lines[] = "  Solución: " . str_replace("\n", "\n  ", $r['workaround']);
                }
                $lines[] = '';
            }
        }

        // 2. Features sin soporte en el destino
        if (! empty($context['unsupported'])) {
            $lines[] = '⛔ FUNCIONALIDADES SIN EQUIVALENTE EN DESTINO:';
            foreach ($context['unsupported'] as $f) {
                $lines[] = "  - {$f['feature_name']}: {$f['note']}";
            }
            $lines[] = '';
        }

        // 3. Reglas de conversión (el núcleo del diccionario)
        if (! empty($context['rules'])) {
            $lines[] = '📋 REGLAS DE CONVERSIÓN:';
            $byFeature = [];
            foreach ($context['rules'] as $rule) {
                $feat = $rule['feature'] ?? 'general';
                $byFeature[$feat][] = $rule;
            }
            foreach ($byFeature as $feature => $featureRules) {
                $lines[] = "  [Feature: {$feature}]";
                foreach ($featureRules as $rule) {
                    $lines[] = "  Regla: {$rule['rule_name']}";
                    if (! empty($rule['condition'])) {
                        $lines[] = "  Condición: {$rule['condition']}";
                    }
                    $lines[] = "  Origen: {$rule['source_intent']}";
                    $lines[] = "  Destino:";
                    // Indentar la plantilla para mayor legibilidad
                    $templateLines = explode("\n", $rule['target_template']);
                    foreach ($templateLines as $tl) {
                        $lines[] = "    {$tl}";
                    }
                    if (! empty($rule['notes'])) {
                        $lines[] = "  Notas: {$rule['notes']}";
                    }
                    $lines[] = '';
                }
            }
        }

        // 4. Equivalencias de funcionalidades
        if (! empty($context['equivalences'])) {
            $lines[] = '🔄 EQUIVALENCIAS DE FUNCIONALIDADES:';
            foreach ($context['equivalences'] as $eq) {
                $mapIcon = match ($eq['mapping_type'] ?? 'partial') {
                    'direct'      => '✅',
                    'partial'     => '⚠️',
                    'workaround'  => '🔧',
                    'unsupported' => '❌',
                    default       => '➡️',
                };
                $line = "  {$mapIcon} [{$eq['feature']}] ({$eq['mapping_type']}): {$eq['notes']}";
                $lines[] = $line;
            }
            $lines[] = '';
        }

        // 5. Comandos destino relevantes (referencia de sintaxis)
        if (! empty($context['commands'])) {
            $lines[] = '📖 REFERENCIA DE SINTAXIS EN DESTINO:';
            $byFeature = [];
            foreach ($context['commands'] as $cmd) {
                $byFeature[$cmd['feature']][] = $cmd;
            }
            foreach ($byFeature as $feature => $cmds) {
                $lines[] = "  [Feature: {$feature}]";
                foreach (array_slice($cmds, 0, 3) as $cmd) { // Máximo 3 por feature
                    $lines[] = "  • {$cmd['intent']}:";
                    $lines[] = "    Sintaxis: {$cmd['syntax']}";
                    if (! empty($cmd['example'])) {
                        $lines[] = "    Ejemplo:  {$cmd['example']}";
                    }
                }
            }
            $lines[] = '';
        }

        // 6. Advertencias (warning/info)
        $warnings = array_filter(
            $context['restrictions'] ?? [],
            fn ($r) => ($r['severity'] ?? '') === 'warning'
        );
        if (! empty($warnings)) {
            $lines[] = '⚠️ ADVERTENCIAS:';
            foreach ($warnings as $r) {
                $lines[] = "  [{$r['type']}] {$r['title']}";
                $lines[] = "  → " . $r['description'];
                if (! empty($r['workaround'])) {
                    $lines[] = "  Mitigación: " . str_replace("\n", "\n  ", $r['workaround']);
                }
                $lines[] = '';
            }
        }

        $lines[] = '=== FIN DICCIONARIO ===';

        return implode("\n", $lines);
    }

    /**
     * Resumen compacto del contexto (para logging y debugging).
     */
    public function summarize(array $context): array
    {
        return $context['summary'] ?? [];
    }

    // ─── Implementación privada ───────────────────────────────────────

    private function buildContext(
        string       $sourceVendorSlug,
        string       $targetVendorSlug,
        array        $detectedFeatures,
        ?NetworkDevice $device,
        ?string      $targetOsVersion
    ): array {
        // Resolver IDs de vendors
        $sourceVendor = Vendor::where('slug', $sourceVendorSlug)->first();
        $targetVendor = Vendor::where('slug', $targetVendorSlug)->first();

        if (! $sourceVendor || ! $targetVendor) {
            Log::warning("DictionaryService: vendor no encontrado", [
                'source' => $sourceVendorSlug,
                'target' => $targetVendorSlug,
            ]);
            return $this->emptyContext();
        }

        // Resolver feature IDs y nombres
        $featureMap = Feature::whereIn('slug', $detectedFeatures)
            ->pluck('name', 'slug')
            ->toArray();
        $featureIds = Feature::whereIn('slug', $detectedFeatures)
            ->pluck('id')
            ->toArray();

        // ── 1. Equivalencias ─────────────────────────────────────
        $equivalences = $this->fetchEquivalences(
            $sourceVendor->id,
            $targetVendor->id,
            $featureIds
        );

        // ── 2. Comandos destino ───────────────────────────────────
        $commands = $this->fetchCommands(
            $targetVendor->id,
            $featureIds
        );

        // ── 3. Reglas de conversión ───────────────────────────────
        $rules = ConversionRule::toPromptArray(
            ConversionRule::forPrompt($sourceVendorSlug, $targetVendorSlug, $detectedFeatures)
        );

        // ── 4. Restricciones ─────────────────────────────────────
        $restrictions = $this->fetchRestrictions(
            $sourceVendorSlug,
            $targetVendorSlug,
            $detectedFeatures,
            $targetOsVersion
        );

        // ── 5. Features no soportadas en destino ─────────────────
        $unsupported = $this->findUnsupportedFeatures(
            $targetVendor->id,
            $featureIds,
            $featureMap
        );

        // ── 6. Resumen ────────────────────────────────────────────
        $summary = [
            'source_vendor'      => $sourceVendorSlug,
            'target_vendor'      => $targetVendorSlug,
            'features_queried'   => count($detectedFeatures),
            'equivalences_found' => count($equivalences),
            'commands_found'     => count($commands),
            'rules_found'        => count($rules),
            'restrictions_found' => count($restrictions),
            'unsupported_count'  => count($unsupported),
            'critical_count'     => count(array_filter(
                $restrictions,
                fn ($r) => ($r['severity'] ?? '') === 'critical'
            )),
            'has_blocking_issue' => ! empty($unsupported)
                || count(array_filter(
                    $restrictions,
                    fn ($r) => ($r['severity'] ?? '') === 'critical'
                )) > 0,
        ];

        return compact('equivalences', 'commands', 'rules', 'restrictions', 'unsupported', 'summary');
    }

    /**
     * Consulta equivalencias de funcionalidades para el par de vendors.
     */
    private function fetchEquivalences(int $sourceId, int $targetId, array $featureIds): array
    {
        if (empty($featureIds)) return [];

        return FeatureEquivalence::with(['feature:id,slug,name'])
            ->where('source_vendor_id', $sourceId)
            ->where('target_vendor_id', $targetId)
            ->whereIn('feature_id', $featureIds)
            ->get()
            ->map(fn ($eq) => [
                'feature'      => $eq->feature?->slug ?? '?',
                'feature_name' => $eq->feature?->name ?? '?',
                'mapping_type' => $eq->mapping_type,
                'notes'        => $eq->conversion_notes ?? $eq->notes ?? '',
            ])
            ->values()
            ->all();
    }

    /**
     * Consulta comandos del vendor destino para las features detectadas.
     */
    private function fetchCommands(int $targetVendorId, array $featureIds): array
    {
        if (empty($featureIds)) return [];

        return VendorCommand::with(['feature:id,slug,name'])
            ->where('vendor_id', $targetVendorId)
            ->whereIn('feature_id', $featureIds)
            ->where('active', true)
            ->get()
            ->map(fn ($cmd) => [
                'feature' => $cmd->feature?->slug ?? '?',
                'intent'  => $cmd->intent,
                'syntax'  => $cmd->syntax,
                'example' => $cmd->example ?? '',
                'notes'   => $cmd->notes ?? '',
            ])
            ->values()
            ->all();
    }

    /**
     * Consulta restricciones aplicables y las formatea para el prompt.
     */
    private function fetchRestrictions(
        string  $sourceSlug,
        string  $targetSlug,
        array   $featureSlugs,
        ?string $targetOsVersion
    ): array {
        return ConversionRestriction::forPrompt(
            $sourceSlug,
            $targetSlug,
            $featureSlugs,
            $targetOsVersion
        )
        ->map(fn (ConversionRestriction $r) => [
            'title'       => $r->title,
            'type'        => $r->restriction_type,
            'severity'    => $r->severity,
            'description' => $r->description,
            'workaround'  => $r->workaround,
            'feature'     => $r->feature?->slug,
        ])
        ->values()
        ->all();
    }

    /**
     * Identifica features detectadas en origen que no tienen soporte en el destino.
     *
     * Consulta vendor_features para verificar si la feature está marcada
     * como soportada en el vendor destino.
     */
    private function findUnsupportedFeatures(
        int   $targetVendorId,
        array $featureIds,
        array $featureMap
    ): array {
        if (empty($featureIds)) return [];

        // Features que SÍ están soportadas en el vendor destino
        $supported = \App\Models\VendorFeature::where('vendor_id', $targetVendorId)
            ->whereIn('feature_id', $featureIds)
            ->where(fn ($q) => $q->where('supported', true)->orWhereNull('supported'))
            ->pluck('feature_id')
            ->toArray();

        // Construir mapa id → Feature para los IDs no soportados
        $featureById = Feature::whereIn('id', $featureIds)
            ->get(['id', 'slug', 'name'])
            ->keyBy('id');

        $unsupported = [];
        foreach ($featureIds as $featureId) {
            if (! in_array($featureId, $supported, true)) {
                $feat = $featureById->get($featureId);
                $unsupported[] = [
                    'feature_id'   => $featureId,
                    'feature_slug' => $feat?->slug ?? "feature_{$featureId}",
                    'feature_name' => $feat?->name ?? $featureMap[$feat?->slug ?? ''] ?? "feature_{$featureId}",
                    'note'         => 'No está catalogada como soportada en el vendor destino',
                ];
            }
        }

        return $unsupported;
    }

    private function emptyContext(): array
    {
        return [
            'equivalences'  => [],
            'commands'       => [],
            'rules'          => [],
            'restrictions'   => [],
            'unsupported'    => [],
            'summary'        => [
                'source_vendor'      => '',
                'target_vendor'      => '',
                'features_queried'   => 0,
                'equivalences_found' => 0,
                'commands_found'     => 0,
                'rules_found'        => 0,
                'restrictions_found' => 0,
                'unsupported_count'  => 0,
                'critical_count'     => 0,
                'has_blocking_issue' => false,
            ],
        ];
    }

    private function cacheKey(
        string  $sourceSlug,
        string  $targetSlug,
        array   $features,
        ?string $targetVersion
    ): string {
        sort($features);
        return 'dict_ctx_' . md5(
            "{$sourceSlug}|{$targetSlug}|" . implode(',', $features) . "|{$targetVersion}"
        );
    }
}
