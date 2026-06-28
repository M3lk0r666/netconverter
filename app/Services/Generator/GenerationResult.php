<?php

declare(strict_types=1);

namespace App\Services\Generator;

/**
 * Resultado de la generación determinista de configuración.
 *
 * Contiene la configuración generada más metadatos de cobertura:
 *   - generatedFeatures : features convertidas exitosamente (incluir en prompt LLM sin duplicar)
 *   - pendingFeatures   : features que necesitan atención del LLM (completar)
 *   - blockedFeatures   : features con restricciones críticas (dejar como comentarios)
 *   - coveragePercent   : porcentaje cubierto de forma determinista
 *
 * Flujo en ConversionService:
 *   GeneratorFactory::make($targetVendor)->generate($device) → GenerationResult
 *   → toLlmBlock() se inyecta en el prompt como "configuración base"
 *   → LLM completa los pendientes y refina
 *   → ConversionValidator valida cobertura final
 */
class GenerationResult
{
    public function __construct(
        /** Configuración generada en texto plano — ya es sintácticamente válida */
        public readonly string $config,

        /** Vendor destino (slug: extreme-exos, aruba-os-cx, ...) */
        public readonly string $vendor,

        /** Features convertidas exitosamente: ['hostname', 'vlans', 'stp', ...] */
        public readonly array  $generatedFeatures,

        /**
         * Features que el LLM debe completar.
         * Formato: ['feature_name' => 'razón / contexto adicional']
         */
        public readonly array  $pendingFeatures,

        /**
         * Features bloqueadas por restricciones críticas.
         * Formato: ['feature_name' => 'descripción de la restricción']
         */
        public readonly array  $blockedFeatures,

        /** Advertencias informativas no críticas */
        public readonly array  $warnings,

        /** Porcentaje de features cubiertas de forma determinista (0–100) */
        public readonly float  $coveragePercent,

        /**
         * Mapa de nombres de puertos origen → destino.
         * Ej: ['GigabitEthernet1/0/1' => '1:1', 'GigabitEthernet1/0/2' => '1:2']
         * Útil para que el LLM sepa cómo se tradujeron los puertos.
         */
        public readonly array  $portMap,
    ) {}

    // ─── Consultas de estado ──────────────────────────────────────

    /**
     * ¿Se generó algo útil?
     */
    public function isSuccessful(): bool
    {
        return trim($this->config) !== '' && ! empty($this->generatedFeatures);
    }

    /**
     * ¿Hay features que el LLM debe completar?
     */
    public function hasPendingWork(): bool
    {
        return ! empty($this->pendingFeatures);
    }

    /**
     * ¿Hay restricciones críticas?
     */
    public function hasBlockedFeatures(): bool
    {
        return ! empty($this->blockedFeatures);
    }

    // ─── Serialización para el prompt LLM ────────────────────────

    /**
     * Genera el bloque de instrucción que se inyecta en el prompt del LLM.
     *
     * El LLM recibe:
     *  1. La configuración base ya generada (no tocar ni duplicar)
     *  2. Lista de features ya cubiertas
     *  3. Lista de pendientes a completar
     *  4. Lista de bloqueadas (dejar como comentarios, no generar comandos inventados)
     */
    public function toLlmBlock(): string
    {
        $lines = [];

        $lines[] = '=== CONFIGURACIÓN BASE GENERADA (determinista) ===';
        $lines[] = '# Esta sección fue generada automáticamente con reglas validadas.';
        $lines[] = '# NO modificar, duplicar ni eliminar ninguno de estos comandos.';
        $lines[] = '';
        $lines[] = $this->config;
        $lines[] = '=== FIN CONFIGURACIÓN BASE ===';
        $lines[] = '';

        if (! empty($this->generatedFeatures)) {
            $lines[] = 'FEATURES YA CONVERTIDAS — no duplicar en tu respuesta:';
            foreach ($this->generatedFeatures as $f) {
                $lines[] = "  ✓ {$f}";
            }
            $lines[] = '';
        }

        if (! empty($this->pendingFeatures)) {
            $lines[] = 'PENDIENTES — analiza la configuración origen y completa si tienes contexto suficiente:';
            foreach ($this->pendingFeatures as $feature => $reason) {
                $lines[] = "  ➜ {$feature}: {$reason}";
            }
            $lines[] = '';
        }

        if (! empty($this->blockedFeatures)) {
            $lines[] = 'BLOQUEADAS — restricciones conocidas. Mantener como comentarios en la config, NO generar comandos inventados:';
            foreach ($this->blockedFeatures as $feature => $reason) {
                $lines[] = "  ✗ {$feature}: {$reason}";
            }
            $lines[] = '';
        }

        if (! empty($this->portMap)) {
            $lines[] = 'MAPA DE PUERTOS (origen → destino):';
            foreach ($this->portMap as $src => $dst) {
                $lines[] = "  {$src} → {$dst}";
            }
            $lines[] = '# IMPORTANTE: Verificar numeración de puertos contra el hardware real.';
            $lines[] = '';
        }

        $lines[] = sprintf(
            'COBERTURA DETERMINISTA: %.0f%% (%d generadas / %d pendientes / %d bloqueadas)',
            $this->coveragePercent,
            count($this->generatedFeatures),
            count($this->pendingFeatures),
            count($this->blockedFeatures),
        );

        return implode("\n", $lines);
    }

    /**
     * Resumen compacto para logging y métricas.
     */
    public function toSummary(): array
    {
        return [
            'vendor'           => $this->vendor,
            'coverage_percent' => round($this->coveragePercent, 1),
            'generated'        => count($this->generatedFeatures),
            'pending'          => count($this->pendingFeatures),
            'blocked'          => count($this->blockedFeatures),
            'warnings'         => count($this->warnings),
            'config_lines'     => $this->config !== '' ? substr_count($this->config, "\n") + 1 : 0,
        ];
    }
}
