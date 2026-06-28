<?php

declare(strict_types=1);

namespace App\NetworkModel\Entities;

/**
 * Representa una VLAN definida en el equipo origen.
 */
class VLAN
{
    public function __construct(
        public int     $id,
        public string  $name        = '',
        public bool    $active      = true,
        public ?string $description = null,
    ) {}

    public function toArray(): array
    {
        return [
            'id'          => $this->id,
            'name'        => $this->name,
            'active'      => $this->active,
            'description' => $this->description,
        ];
    }

    public static function fromArray(array $data): self
    {
        return new self(
            id:          (int) $data['id'],
            name:        $data['name']        ?? '',
            active:      (bool) ($data['active'] ?? true),
            description: $data['description'] ?? null,
        );
    }
}
