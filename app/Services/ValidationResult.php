<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Resultado de la validación post-generación.
 *
 * El ConversionValidator compara las features detectadas en el origen
 * contra lo que aparece en la configuración final generada,
 * y produce este objeto con el análisis de cobertura.
 */
class ValidationResult
{
    public function __construct(
        /** Vendor destino validado */
        public readonly string $vendor,

        /** Features detectadas en el equipo origen */
        public readonly array  $sourceFeatures,

        /** Features encontradas en la configuración generada */
        public readonly array  $presentInOutput,

        /** Features del origen que NO aparecen en la config generada */
        public readonly array  $missingFromOutput,

        /** Features bloqueadas por restricciones (esperado que falten) */
        public readonly array  $blockedFeatures,

        /** Advertencias de validación (no críticas) */
        public readonly array  $warnings,

        /** Score de cobertura: presentes / (totales - bloqueadas). Rango 0.0–1.0 */
        public readonly float  $coverageScore,

        /** ¿Todas las features convertibles están en la salida? */
        public readonly bool   $isComplete,
    ) {}

    // ─── Consultas ────────────────────────────────────────────────

    /**
     * Cobertura como porcentaje (0–100).
     */
    public function coveragePercent(): float
    {
        return round($this->coverageScore * 100, 1);
    }

    /**
     * ¿Hay features faltantes inesperadas (no bloqueadas)?
     */
    public function hasMissingFeatures(): bool
    {
        return ! empty($this->missingFromOutput);
    }

    /**
     * Nivel de severidad del resultado:
     *   'ok'      → cobertura ≥ 90%
     *   'warning' → cobertura 70–89%
     *   'error'   → cobertura < 70%
     */
    public function severity(): string
    {
        $pct = $this->coveragePercent();
        return match (true) {
            $pct >= 90.0 => 'ok',
            $pct >= 70.0 => 'warning',
            default      => 'error',
        };
    }

    // ─── Serialización ────────────────────────────────────────────

    /**
     * Resumen para logging y almacenamiento.
     */
    public function toArray(): array
    {
        return [
            'vendor'              => $this->vendor,
            'coverage_score'      => $this->coverageScore,
            'coverage_percent'    => $this->coveragePercent(),
            'severity'            => $this->severity(),
            'is_complete'         => $this->isComplete,
            'source_features'     => $this->sourceFeatures,
            'present_in_output'   => $this->presentInOutput,
            'missing_from_output' => $this->missingFromOutput,
            'blocked_features'    => $this->blockedFeatures,
            'warnings'            => $this->warnings,
        ];
    }

    /**
     * Genera bloque de reporte para incluir en la respuesta al usuario.
     */
    public function toReportBlock(): string
    {
        $icon  = match ($this->severity()) {
            'ok'      => '✅',
            'warning' => '⚠️',
            default   => '❌',
        };

        $lines = [];
        $lines[] = "=== VALIDACIÓN DE CONVERSIÓN {$icon} ===";
        $lines[] = sprintf(
            'Cobertura: %.1f%% (%d de %d features convertidas)',
            $this->coveragePercent(),
            count($this->presentInOutput),
            count($this->sourceFeatures) - count($this->blockedFeatures),
        );

        if (! empty($this->presentInOutput)) {
            $lines[] = '';
            $lines[] = 'Features convertidas correctamente:';
            foreach ($this->presentInOutput as $f) {
                $lines[] = "  ✓ {$f}";
            }
        }

        if (! empty($this->missingFromOutput)) {
            $lines[] = '';
            $lines[] = 'Features no detectadas en la configuración generada:';
            foreach ($this->missingFromOutput as $f) {
                $lines[] = "  ✗ {$f}";
            }
        }

        if (! empty($this->blockedFeatures)) {
            $lines[] = '';
            $lines[] = 'Features bloqueadas por restricciones conocidas (esperado):';
            foreach ($this->blockedFeatures as $f => $reason) {
                $lines[] = "  ⊘ {$f}: {$reason}";
            }
        }

        if (! empty($this->warnings)) {
            $lines[] = '';
            $lines[] = 'Advertencias:';
            foreach ($this->warnings as $w) {
                $lines[] = "  ⚠ {$w}";
            }
        }

        $lines[] = '=== FIN VALIDACIÓN ===';

        return implode("\n", $lines);
    }
}
