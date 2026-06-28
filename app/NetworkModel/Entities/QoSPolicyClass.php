<?php

declare(strict_types=1);

namespace App\NetworkModel\Entities;

/**
 * Bloque `class` dentro de una policy-map.
 * Define el tratamiento (acción) para el tráfico clasificado por un class-map.
 *
 * Intención funcional:
 *   "El tráfico de la clase CM-VOICE recibe prioridad de 1 Mbps,
 *    y si excede se descarta sin cola."
 *
 * Equivalencias:
 *   Cisco IOS:    priority 1000 / bandwidth percent 30 / police rate 1m
 *   Huawei VRP:   car cir 1000 / remark dscp af41
 *   Extreme EXOS: configure qosprofile QP7 minbw 30 maxbw 100
 */
class QoSPolicyClass
{
    public function __construct(
        public string  $classMapName,           // nombre del class-map referenciado

        // Garantía de ancho de banda
        public ?int    $bandwidthKbps     = null,   // bandwidth 1000
        public ?int    $bandwidthPercent  = null,   // bandwidth percent 30

        // Prioridad estricta (voz/video)
        public ?int    $priorityKbps      = null,   // priority 1000
        public ?int    $priorityPercent   = null,   // priority percent 10

        // Policer
        public ?int    $policeRateBps     = null,   // police rate 1000000 bps
        public ?int    $policeBurstBytes  = null,   // burst
        public ?string $policeExceedAction= null,   // drop | set-dscp-transmit cs1

        // Marcado
        public ?string $setDscp           = null,   // set dscp ef / af41 / cs3
        public ?string $setCos            = null,   // set cos 5
        public ?string $setPrecedence     = null,   // set precedence 5

        // Cola
        public ?string $queueLimit        = null,   // queue-limit 100 packets
        public bool    $fairQueue         = false,  // fair-queue
        public bool    $shapeAverage      = false,  // shape average
    ) {}

    // ─── Helpers ─────────────────────────────────────────────────

    public function isDefaultClass(): bool
    {
        return $this->classMapName === 'class-default';
    }

    public function hasPriority(): bool
    {
        return $this->priorityKbps !== null || $this->priorityPercent !== null;
    }

    public function hasMarkingAction(): bool
    {
        return $this->setDscp !== null || $this->setCos !== null || $this->setPrecedence !== null;
    }

    // ─── Serialización ────────────────────────────────────────────

    public function toArray(): array
    {
        return [
            'class_map_name'       => $this->classMapName,
            'bandwidth_kbps'       => $this->bandwidthKbps,
            'bandwidth_percent'    => $this->bandwidthPercent,
            'priority_kbps'        => $this->priorityKbps,
            'priority_percent'     => $this->priorityPercent,
            'police_rate_bps'      => $this->policeRateBps,
            'police_burst_bytes'   => $this->policeBurstBytes,
            'police_exceed_action' => $this->policeExceedAction,
            'set_dscp'             => $this->setDscp,
            'set_cos'              => $this->setCos,
            'set_precedence'       => $this->setPrecedence,
            'queue_limit'          => $this->queueLimit,
            'fair_queue'           => $this->fairQueue,
            'shape_average'        => $this->shapeAverage,
        ];
    }

    public static function fromArray(array $data): self
    {
        return new self(
            classMapName:       $data['class_map_name'],
            bandwidthKbps:      isset($data['bandwidth_kbps'])    ? (int) $data['bandwidth_kbps']    : null,
            bandwidthPercent:   isset($data['bandwidth_percent'])  ? (int) $data['bandwidth_percent']  : null,
            priorityKbps:       isset($data['priority_kbps'])      ? (int) $data['priority_kbps']      : null,
            priorityPercent:    isset($data['priority_percent'])    ? (int) $data['priority_percent']    : null,
            policeRateBps:      isset($data['police_rate_bps'])    ? (int) $data['police_rate_bps']    : null,
            policeBurstBytes:   isset($data['police_burst_bytes']) ? (int) $data['police_burst_bytes'] : null,
            policeExceedAction: $data['police_exceed_action'] ?? null,
            setDscp:            $data['set_dscp']             ?? null,
            setCos:             $data['set_cos']              ?? null,
            setPrecedence:      $data['set_precedence']       ?? null,
            queueLimit:         $data['queue_limit']          ?? null,
            fairQueue:          (bool) ($data['fair_queue']   ?? false),
            shapeAverage:       (bool) ($data['shape_average']?? false),
        );
    }
}
