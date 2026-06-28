<?php

declare(strict_types=1);

namespace App\NetworkModel\Entities;

/**
 * Class-map de QoS — define qué tráfico pertenece a una clase.
 *
 * Intención funcional:
 *   Clasificar tráfico según criterios para luego aplicarle un tratamiento
 *   diferenciado en la policy-map.
 *
 * Equivalencias:
 *   Cisco IOS:    class-map match-any CM-VOICE
 *                  match dscp ef
 *   Huawei VRP:   traffic classifier CM-VOICE operator or
 *                  if-match dscp ef
 *   Extreme EXOS: No tiene class-map directa; usa ports + QoS profiles
 */
class QoSClassMap
{
    /**
     * Criterios de matching.
     * Ejemplos: 'dscp ef', 'dscp af41', 'cos 5', 'protocol ip', 'access-group ACL-VOICE'
     *
     * @var string[]
     */
    public array $matchStatements = [];

    public function __construct(
        public string $name,
        public string $matchType = 'match-any',  // match-any | match-all
    ) {}

    // ─── Helpers ─────────────────────────────────────────────────

    public function matchesDscp(): bool
    {
        foreach ($this->matchStatements as $stmt) {
            if (str_starts_with($stmt, 'dscp ')) return true;
        }
        return false;
    }

    public function matchesCos(): bool
    {
        foreach ($this->matchStatements as $stmt) {
            if (str_starts_with($stmt, 'cos ')) return true;
        }
        return false;
    }

    // ─── Serialización ────────────────────────────────────────────

    public function toArray(): array
    {
        return [
            'name'             => $this->name,
            'match_type'       => $this->matchType,
            'match_statements' => $this->matchStatements,
        ];
    }

    public static function fromArray(array $data): self
    {
        $cm = new self(
            name:      $data['name'],
            matchType: $data['match_type'] ?? 'match-any',
        );
        $cm->matchStatements = $data['match_statements'] ?? [];
        return $cm;
    }
}
