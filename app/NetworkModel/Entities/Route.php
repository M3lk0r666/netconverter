<?php

declare(strict_types=1);

namespace App\NetworkModel\Entities;

/**
 * Ruta de red (estática o de protocolo de routing).
 */
class Route
{
    public function __construct(
        public string  $type,         // static | ospf | bgp | rip | connected | default
        public string  $prefix,       // red destino: "0.0.0.0" o "192.168.1.0"
        public string  $mask,         // máscara: "0.0.0.0" o "255.255.255.0"
        public ?string $nextHop       = null,
        public ?string $exitInterface = null,
        public ?int    $metric        = null,
        public ?int    $adminDistance = null,
        public ?string $vrf           = null,
        public ?string $tag           = null,
    ) {}

    public function isDefault(): bool
    {
        return $this->prefix === '0.0.0.0' && $this->mask === '0.0.0.0';
    }

    public function toCidr(): string
    {
        $prefix = 0;
        foreach (explode('.', $this->mask) as $octet) {
            $prefix += substr_count(decbin((int) $octet), '1');
        }
        return "{$this->prefix}/{$prefix}";
    }

    public function toArray(): array
    {
        return [
            'type'           => $this->type,
            'prefix'         => $this->prefix,
            'mask'           => $this->mask,
            'next_hop'       => $this->nextHop,
            'exit_interface' => $this->exitInterface,
            'metric'         => $this->metric,
            'admin_distance' => $this->adminDistance,
            'vrf'            => $this->vrf,
            'tag'            => $this->tag,
        ];
    }

    public static function fromArray(array $data): self
    {
        return new self(
            type:          $data['type'],
            prefix:        $data['prefix'],
            mask:          $data['mask'],
            nextHop:       $data['next_hop']       ?? null,
            exitInterface: $data['exit_interface'] ?? null,
            metric:        isset($data['metric'])         ? (int) $data['metric']         : null,
            adminDistance: isset($data['admin_distance']) ? (int) $data['admin_distance'] : null,
            vrf:           $data['vrf']            ?? null,
            tag:           $data['tag']            ?? null,
        );
    }
}
