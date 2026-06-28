<?php

declare(strict_types=1);

namespace App\Services\Audit;

/**
 * Reporte completo de auditoría de migración.
 *
 * Contiene todos los hallazgos agrupados por categoría,
 * el porcentaje de equivalencia ponderado y el nivel de riesgo global.
 *
 * Pesos de equivalencia por categoría (suman 100):
 *   vlan      → 20 pts  (base de toda la configuración L2)
 *   routing   → 20 pts  (conectividad L3 — crítica)
 *   interface → 15 pts  (asignación de puertos)
 *   service   → 15 pts  (SNMP, NTP, Syslog, SSH, AAA)
 *   stp       → 10 pts  (estabilidad de red)
 *   lacp      → 10 pts  (redundancia de enlaces)
 *   trunk     →  5 pts  (cobertura de VLANs en trunks)
 *   acl       →  3 pts  (casi siempre restringido en EXOS)
 *   vrf       →  2 pts  (casi siempre no soportado en EXOS)
 */
class AuditReport
{
    /** Nivel de riesgo global */
    public const RISK_CRITICAL = 'critical'; // equivalencia < 60%
    public const RISK_HIGH     = 'high';     // equivalencia 60–74%
    public const RISK_MEDIUM   = 'medium';   // equivalencia 75–89%
    public const RISK_LOW      = 'low';      // equivalencia ≥ 90%

    /** Pesos por categoría para el cálculo de equivalencia */
    private const CATEGORY_WEIGHTS = [
        AuditFinding::CAT_VLAN      => 20,
        AuditFinding::CAT_ROUTING   => 20,
        AuditFinding::CAT_INTERFACE => 15,
        AuditFinding::CAT_SERVICE   => 15,
        AuditFinding::CAT_STP       => 10,
        AuditFinding::CAT_LACP      => 10,
        AuditFinding::CAT_TRUNK     =>  5,
        AuditFinding::CAT_ACL       =>  3,
        AuditFinding::CAT_VRF       =>  2,
    ];

    public function __construct(
        /** Vendor de origen */
        public readonly string $sourceVendor,

        /** Vendor de destino */
        public readonly string $targetVendor,

        /** Todos los hallazgos de la auditoría */
        public readonly array  $findings,

        /**
         * Score por categoría (0.0–1.0).
         * Ej: ['vlan' => 0.95, 'routing' => 1.0, 'acl' => 0.0, ...]
         */
        public readonly array  $categoryScores,

        /** Porcentaje de equivalencia ponderado (0–100) */
        public readonly float  $equivalencePercent,

        /** Nivel de riesgo global */
        public readonly string $riskLevel,

        /** Fecha de generación */
        public readonly string $generatedAt,
    ) {}

    // ─── Consultas ────────────────────────────────────────────────

    /** @return AuditFinding[] */
    public function findingsBySeverity(string $severity): array
    {
        return array_values(array_filter(
            $this->findings,
            fn (AuditFinding $f) => $f->severity === $severity
        ));
    }

    /** @return AuditFinding[] */
    public function findingsByCategory(string $category): array
    {
        return array_values(array_filter(
            $this->findings,
            fn (AuditFinding $f) => $f->category === $category
        ));
    }

    public function criticalCount(): int
    {
        return count($this->findingsBySeverity(AuditFinding::SEV_CRITICAL));
    }

    public function warningCount(): int
    {
        return count($this->findingsBySeverity(AuditFinding::SEV_WARNING));
    }

    public function hasCriticalFindings(): bool
    {
        return $this->criticalCount() > 0;
    }

    public function riskIcon(): string
    {
        return match ($this->riskLevel) {
            self::RISK_CRITICAL => '🔴',
            self::RISK_HIGH     => '🟠',
            self::RISK_MEDIUM   => '🟡',
            self::RISK_LOW      => '🟢',
            default             => '⚪',
        };
    }

    // ─── Serialización ────────────────────────────────────────────

    public function toArray(): array
    {
        return [
            'source_vendor'        => $this->sourceVendor,
            'target_vendor'        => $this->targetVendor,
            'equivalence_percent'  => $this->equivalencePercent,
            'risk_level'           => $this->riskLevel,
            'generated_at'         => $this->generatedAt,
            'summary' => [
                'total_findings'   => count($this->findings),
                'critical'         => $this->criticalCount(),
                'warnings'         => $this->warningCount(),
                'info'             => count($this->findingsBySeverity(AuditFinding::SEV_INFO)),
                'ok'               => count($this->findingsBySeverity(AuditFinding::SEV_OK)),
            ],
            'category_scores'  => array_map(
                fn ($s) => round($s * 100, 1),
                $this->categoryScores
            ),
            'findings' => array_map(fn (AuditFinding $f) => $f->toArray(), $this->findings),
        ];
    }

    /**
     * Genera un reporte en texto plano para incluir en el resultado de la conversión.
     */
    public function toTextReport(): string
    {
        $icon = $this->riskIcon();
        $lines = [];

        $lines[] = '╔══════════════════════════════════════════════════════════════╗';
        $lines[] = "║  AUDITORÍA DE MIGRACIÓN {$icon}                                    ║";
        $lines[] = '╚══════════════════════════════════════════════════════════════╝';
        $lines[] = '';
        $lines[] = sprintf(
            'Equivalencia funcional: %.1f%%   Riesgo: %s (%s)',
            $this->equivalencePercent,
            strtoupper($this->riskLevel),
            $icon
        );
        $lines[] = sprintf(
            'Hallazgos: %d críticos / %d advertencias / %d informativos',
            $this->criticalCount(),
            $this->warningCount(),
            count($this->findingsBySeverity(AuditFinding::SEV_INFO))
        );
        $lines[] = '';

        // Scores por categoría
        $lines[] = '── Equivalencia por categoría ──────────────────────────────';
        foreach ($this->categoryScores as $cat => $score) {
            $pct  = round($score * 100);
            $bar  = str_repeat('█', (int) ($pct / 10)) . str_repeat('░', 10 - (int) ($pct / 10));
            $flag = $pct < 60 ? ' ←' : '';
            $lines[] = sprintf('  %-12s %s %3d%%%s', $cat, $bar, $pct, $flag);
        }
        $lines[] = '';

        // Hallazgos críticos primero
        $criticals = $this->findingsBySeverity(AuditFinding::SEV_CRITICAL);
        if (! empty($criticals)) {
            $lines[] = '── Hallazgos CRÍTICOS ──────────────────────────────────────';
            foreach ($criticals as $f) {
                $lines[] = "  🔴 [{$f->category}] {$f->title}";
                $lines[] = "     {$f->description}";
                if ($f->sourceValue) {
                    $lines[] = "     Origen  : {$f->sourceValue}";
                }
                if ($f->targetValue) {
                    $lines[] = "     Destino : {$f->targetValue}";
                }
                if ($f->recommendation) {
                    $lines[] = "     ► {$f->recommendation}";
                }
                $lines[] = '';
            }
        }

        // Advertencias
        $warnings = $this->findingsBySeverity(AuditFinding::SEV_WARNING);
        if (! empty($warnings)) {
            $lines[] = '── Advertencias ────────────────────────────────────────────';
            foreach ($warnings as $f) {
                $lines[] = "  ⚠️  [{$f->category}] {$f->title}";
                $lines[] = "     {$f->description}";
                if ($f->recommendation) {
                    $lines[] = "     ► {$f->recommendation}";
                }
                $lines[] = '';
            }
        }

        // Informativos (solo si hay)
        $infos = $this->findingsBySeverity(AuditFinding::SEV_INFO);
        if (! empty($infos)) {
            $lines[] = '── Informativos ────────────────────────────────────────────';
            foreach ($infos as $f) {
                $lines[] = "  ℹ️  [{$f->category}] {$f->title}";
            }
            $lines[] = '';
        }

        $lines[] = '────────────────────────────────────────────────────────────';
        $lines[] = "Generado: {$this->generatedAt}";

        return implode("\n", $lines);
    }

    // ─── Factory ──────────────────────────────────────────────────

    /**
     * Construye un AuditReport a partir de findings y scores por categoría.
     * Calcula equivalencia ponderada y nivel de riesgo automáticamente.
     *
     * @param array<string, float> $categoryScores Mapa categoría → score 0.0–1.0
     * @param AuditFinding[]       $findings
     */
    public static function build(
        string $sourceVendor,
        string $targetVendor,
        array  $findings,
        array  $categoryScores
    ): self {
        // Calcular equivalencia ponderada
        $totalWeight     = 0;
        $weightedScore   = 0.0;

        foreach (self::CATEGORY_WEIGHTS as $cat => $weight) {
            $score = $categoryScores[$cat] ?? null;
            if ($score !== null) {
                $weightedScore += $score * $weight;
                $totalWeight   += $weight;
            }
        }

        $equivalencePct = $totalWeight > 0
            ? round($weightedScore / $totalWeight * 100, 1)
            : 0.0;

        // Determinar nivel de riesgo
        $riskLevel = match (true) {
            $equivalencePct < 60.0  => self::RISK_CRITICAL,
            $equivalencePct < 75.0  => self::RISK_HIGH,
            $equivalencePct < 90.0  => self::RISK_MEDIUM,
            default                 => self::RISK_LOW,
        };

        // Escalar críticos override riesgo mínimo a HIGH
        $criticalCount = count(array_filter(
            $findings,
            fn (AuditFinding $f) => $f->isCritical()
        ));
        if ($criticalCount > 0 && $riskLevel === self::RISK_LOW) {
            $riskLevel = self::RISK_MEDIUM;
        }

        return new self(
            sourceVendor:       $sourceVendor,
            targetVendor:       $targetVendor,
            findings:           $findings,
            categoryScores:     $categoryScores,
            equivalencePercent: $equivalencePct,
            riskLevel:          $riskLevel,
            generatedAt:        date('Y-m-d H:i:s'),
        );
    }
}
