<?php

declare(strict_types=1);

namespace App\NetworkModel\Entities;

/**
 * Virtual Routing and Forwarding (VRF) — instancia de tabla de rutas separada.
 *
 * Intención funcional:
 *   Un VRF aísla planos de enrutamiento dentro del mismo equipo.
 *   Común en: gestión out-of-band, servicios diferenciados, MPLS L3VPN.
 *
 * Equivalencias entre fabricantes:
 *   Cisco IOS:    vrf definition MGMT / ip vrf MGMT (legacy)
 *   Cisco NX-OS:  vrf context MGMT
 *   Huawei VRP:   ip vpn-instance MGMT
 *   Extreme EXOS: No soporta VRF completo (solo Default VR y MGMT VR nativos)
 *                 → PENDIENTE de mapeo manual
 */
class VRFConfig
{
    /** @var string[] Route targets para importar (BGP MPLS VPN) */
    public array $routeTargetImport = [];

    /** @var string[] Route targets para exportar */
    public array $routeTargetExport = [];

    /**
     * Interfaces asignadas a este VRF.
     * Se puebla en post-procesamiento del parser al detectar `ip vrf forwarding NAME`.
     * @var string[]
     */
    public array $interfaces = [];

    public function __construct(
        public string  $name,
        public ?string $rd          = null,    // Route Distinguisher: "65000:1"
        public ?string $description = null,
        public bool    $ipv4        = true,
        public bool    $ipv6        = false,
    ) {}

    // ─── Helpers ─────────────────────────────────────────────────

    public function isMgmtVrf(): bool
    {
        return in_array(strtoupper($this->name), ['MGMT', 'MANAGEMENT', 'OOB', 'MGMTVRF'], true);
    }

    public function hasMpls(): bool
    {
        return ! empty($this->routeTargetImport) || ! empty($this->routeTargetExport);
    }

    // ─── Serialización ────────────────────────────────────────────

    public function toArray(): array
    {
        return [
            'name'                 => $this->name,
            'rd'                   => $this->rd,
            'description'          => $this->description,
            'ipv4'                 => $this->ipv4,
            'ipv6'                 => $this->ipv6,
            'route_target_import'  => $this->routeTargetImport,
            'route_target_export'  => $this->routeTargetExport,
            'interfaces'           => $this->interfaces,
        ];
    }

    public static function fromArray(array $data): self
    {
        $vrf = new self(
            name:        $data['name'],
            rd:          $data['rd']          ?? null,
            description: $data['description'] ?? null,
            ipv4:        (bool) ($data['ipv4'] ?? true),
            ipv6:        (bool) ($data['ipv6'] ?? false),
        );

        $vrf->routeTargetImport = $data['route_target_import'] ?? [];
        $vrf->routeTargetExport = $data['route_target_export'] ?? [];
        $vrf->interfaces        = $data['interfaces']          ?? [];

        return $vrf;
    }
}
