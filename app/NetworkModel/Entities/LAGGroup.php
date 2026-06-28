<?php

declare(strict_types=1);

namespace App\NetworkModel\Entities;

/**
 * Grupo de agregación de enlaces (LAG / LACP / Port-Channel).
 *
 * Consolida la información del Port-channel y de los miembros físicos
 * que tienen `channel-group X mode Y` configurado.
 */
class LAGGroup
{
    public function __construct(
        public int    $id,                           // Número de Port-channel (1, 2, ...)
        public string $mode          = 'lacp-active', // lacp-active | lacp-passive | static
        /** @var string[] Nombres de interfaces miembro */
        public array  $members       = [],
        public ?string $description  = null,
        public string  $hashAlgorithm = 'address-based-L2', // para EXOS
        public bool    $mlag          = false,        // flag para Sprint 4
    ) {}

    public function toArray(): array
    {
        return [
            'id'             => $this->id,
            'mode'           => $this->mode,
            'members'        => $this->members,
            'description'    => $this->description,
            'hash_algorithm' => $this->hashAlgorithm,
            'mlag'           => $this->mlag,
        ];
    }

    public static function fromArray(array $data): self
    {
        return new self(
            id:            (int) $data['id'],
            mode:          $data['mode']           ?? 'lacp-active',
            members:       $data['members']        ?? [],
            description:   $data['description']    ?? null,
            hashAlgorithm: $data['hash_algorithm'] ?? 'address-based-L2',
            mlag:          (bool) ($data['mlag']   ?? false),
        );
    }
}
