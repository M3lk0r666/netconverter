<?php

declare(strict_types=1);

namespace App\NetworkModel\Entities;

/**
 * Configuración global de Spanning Tree.
 * Soporta PVST+, Rapid-PVST y MSTP.
 */
class STPConfig
{
    public function __construct(
        public string  $mode              = 'rstp',   // pvst | rapid-pvst | mstp | rstp
        public ?string $mstRegion         = null,
        public ?int    $mstRevision       = null,
        /** @var STPInstance[] */
        public array   $instances         = [],
        /** @var array<int, int> VLAN ID → priority (PVST/Rapid-PVST) */
        public array   $vlanPriorities    = [],
        public ?int    $globalPriority    = null,
        public bool    $portfastDefault   = false,
        public bool    $bpduguardDefault  = false,
        public bool    $loopguardDefault  = false,
    ) {}

    public function isMSTP(): bool
    {
        return $this->mode === 'mstp';
    }

    public function toArray(): array
    {
        return [
            'mode'              => $this->mode,
            'mst_region'        => $this->mstRegion,
            'mst_revision'      => $this->mstRevision,
            'instances'         => array_map(fn (STPInstance $i) => $i->toArray(), $this->instances),
            'vlan_priorities'   => $this->vlanPriorities,
            'global_priority'   => $this->globalPriority,
            'portfast_default'  => $this->portfastDefault,
            'bpduguard_default' => $this->bpduguardDefault,
            'loopguard_default' => $this->loopguardDefault,
        ];
    }

    public static function fromArray(array $data): self
    {
        $stp = new self(
            mode:             $data['mode']              ?? 'rstp',
            mstRegion:        $data['mst_region']        ?? null,
            mstRevision:      isset($data['mst_revision']) ? (int) $data['mst_revision'] : null,
            vlanPriorities:   $data['vlan_priorities']   ?? [],
            globalPriority:   isset($data['global_priority']) ? (int) $data['global_priority'] : null,
            portfastDefault:  (bool) ($data['portfast_default']  ?? false),
            bpduguardDefault: (bool) ($data['bpduguard_default'] ?? false),
            loopguardDefault: (bool) ($data['loopguard_default'] ?? false),
        );

        $stp->instances = array_map(
            fn (array $i) => STPInstance::fromArray($i),
            $data['instances'] ?? []
        );

        return $stp;
    }
}
