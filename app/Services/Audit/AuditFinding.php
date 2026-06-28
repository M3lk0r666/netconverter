<?php

declare(strict_types=1);

namespace App\Services\Audit;

/**
 * Hallazgo individual de la auditoría de migración.
 *
 * Principio: evalúa FUNCIONALIDAD, no sintaxis.
 *
 * Ejemplo:
 *   category    = 'vlan'
 *   severity    = 'warning'
 *   title       = 'VLAN 200 presente en origen pero no en destino'
 *   sourceValue = 'VLAN 200 (SERVIDORES)'
 *   targetValue = null
 *   recommendation = 'Verificar si la VLAN 200 fue omitida intencionalmente o es error de conversión'
 */
class AuditFinding
{
    // ─── Categorías ───────────────────────────────────────────────
    public const CAT_VLAN      = 'vlan';
    public const CAT_INTERFACE = 'interface';
    public const CAT_TRUNK     = 'trunk';
    public const CAT_LACP      = 'lacp';
    public const CAT_STP       = 'stp';
    public const CAT_ACL       = 'acl';
    public const CAT_ROUTING   = 'routing';
    public const CAT_VRF       = 'vrf';
    public const CAT_SERVICE   = 'service';
    public const CAT_SECURITY  = 'security';

    // ─── Severidades ──────────────────────────────────────────────
    /** Feature completamente ausente o incompatible — impacto en producción */
    public const SEV_CRITICAL = 'critical';

    /** Diferencia funcional que puede impactar el comportamiento */
    public const SEV_WARNING  = 'warning';

    /** Diferencia menor o informativa — no afecta funcionalidad core */
    public const SEV_INFO     = 'info';

    /** Feature completamente equivalente — sin diferencias */
    public const SEV_OK       = 'ok';

    public function __construct(
        /** Categoría funcional del hallazgo */
        public readonly string  $category,

        /** Severidad: critical | warning | info | ok */
        public readonly string  $severity,

        /** Título corto del hallazgo */
        public readonly string  $title,

        /** Descripción detallada de la diferencia funcional */
        public readonly string  $description,

        /** Valor/configuración en el equipo origen */
        public readonly ?string $sourceValue = null,

        /** Valor/configuración en el equipo destino */
        public readonly ?string $targetValue = null,

        /** Recomendación de acción */
        public readonly ?string $recommendation = null,
    ) {}

    // ─── Factories semánticas ─────────────────────────────────────

    public static function ok(string $category, string $title, string $description = ''): self
    {
        return new self(
            category:    $category,
            severity:    self::SEV_OK,
            title:       $title,
            description: $description ?: $title,
        );
    }

    public static function info(
        string $category, string $title, string $description,
        ?string $source = null, ?string $target = null, ?string $rec = null
    ): self {
        return new self($category, self::SEV_INFO, $title, $description, $source, $target, $rec);
    }

    public static function warning(
        string $category, string $title, string $description,
        ?string $source = null, ?string $target = null, ?string $rec = null
    ): self {
        return new self($category, self::SEV_WARNING, $title, $description, $source, $target, $rec);
    }

    public static function critical(
        string $category, string $title, string $description,
        ?string $source = null, ?string $target = null, ?string $rec = null
    ): self {
        return new self($category, self::SEV_CRITICAL, $title, $description, $source, $target, $rec);
    }

    // ─── Presentación ─────────────────────────────────────────────

    public function severityIcon(): string
    {
        return match ($this->severity) {
            self::SEV_CRITICAL => '🔴',
            self::SEV_WARNING  => '⚠️',
            self::SEV_INFO     => 'ℹ️',
            self::SEV_OK       => '✅',
            default            => '•',
        };
    }

    public function isCritical(): bool { return $this->severity === self::SEV_CRITICAL; }
    public function isWarning(): bool  { return $this->severity === self::SEV_WARNING; }
    public function isOk(): bool       { return $this->severity === self::SEV_OK; }

    public function toArray(): array
    {
        return [
            'category'       => $this->category,
            'severity'       => $this->severity,
            'title'          => $this->title,
            'description'    => $this->description,
            'source_value'   => $this->sourceValue,
            'target_value'   => $this->targetValue,
            'recommendation' => $this->recommendation,
        ];
    }
}
