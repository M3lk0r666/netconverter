<?php

declare(strict_types=1);

namespace App\NetworkModel\Entities;

/**
 * Policy-map de QoS — agrupa clases con sus acciones de tratamiento.
 *
 * Intención funcional:
 *   Define cómo se trata cada clase de tráfico en una dirección
 *   (ingress/egress) de una interfaz.
 *
 * Equivalencias:
 *   Cisco IOS:    policy-map PM-WAN-OUT
 *   Huawei VRP:   traffic policy TP-WAN-OUT
 *   Extreme EXOS: configure qosprofile / configure port qosprofile
 *
 * Aplicación en interfaces via:
 *   NetworkInterface::$ingressPolicy  → service-policy input PM-WAN-IN
 *   NetworkInterface::$egressPolicy   → service-policy output PM-WAN-OUT
 */
class QoSPolicy
{
    /** @var QoSPolicyClass[] */
    public array $classes = [];

    public function __construct(
        public string  $name,
        public ?string $description = null,
    ) {}

    // ─── Helpers ─────────────────────────────────────────────────

    /** ¿Tiene clase de prioridad estricta? (indica tráfico de voz/video). */
    public function hasPriorityQueue(): bool
    {
        foreach ($this->classes as $class) {
            if ($class->hasPriority()) return true;
        }
        return false;
    }

    /** Clases que realizan marcado de DSCP/CoS. */
    public function markingClasses(): array
    {
        return array_values(array_filter(
            $this->classes,
            fn (QoSPolicyClass $c) => $c->hasMarkingAction()
        ));
    }

    /** Clase default (catch-all). */
    public function defaultClass(): ?QoSPolicyClass
    {
        foreach ($this->classes as $class) {
            if ($class->isDefaultClass()) return $class;
        }
        return null;
    }

    // ─── Serialización ────────────────────────────────────────────

    public function toArray(): array
    {
        return [
            'name'        => $this->name,
            'description' => $this->description,
            'classes'     => array_map(fn (QoSPolicyClass $c) => $c->toArray(), $this->classes),
        ];
    }

    public static function fromArray(array $data): self
    {
        $policy = new self(
            name:        $data['name'],
            description: $data['description'] ?? null,
        );

        $policy->classes = array_map(
            fn (array $c) => QoSPolicyClass::fromArray($c),
            $data['classes'] ?? []
        );

        return $policy;
    }
}
