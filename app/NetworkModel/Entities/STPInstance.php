<?php

declare(strict_types=1);

namespace App\NetworkModel\Entities;

/**
 * Instancia MSTP (MSTI).
 * Agrupa VLANs bajo un árbol de spanning tree independiente.
 */
class STPInstance
{
    public function __construct(
        public int   $id,              // 0 = CIST, 1..64 = MSTIs
        /** @var int[] */
        public array $vlans    = [],
        public ?int  $priority = null,  // null = default (32768)
    ) {}

    public function toArray(): array
    {
        return [
            'id'       => $this->id,
            'vlans'    => $this->vlans,
            'priority' => $this->priority,
        ];
    }

    public static function fromArray(array $data): self
    {
        return new self(
            id:       (int) $data['id'],
            vlans:    array_map('intval', $data['vlans'] ?? []),
            priority: isset($data['priority']) ? (int) $data['priority'] : null,
        );
    }
}
