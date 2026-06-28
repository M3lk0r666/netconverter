<?php

declare(strict_types=1);

namespace App\NetworkModel\Entities;

/**
 * Interfaz de red del equipo origen.
 *
 * Cubre puertos físicos, Port-channels (LAG), SVIs y loopbacks.
 * El modo determina cómo se mapea a la sintaxis del vendor destino.
 *
 * Modos:
 *   access     → puerto de acceso a una VLAN
 *   trunk      → puerto trunk con múltiples VLANs
 *   routed     → puerto L3 (no switchport)
 *   svi        → interfaz virtual de VLAN (Vlan100 en IOS)
 *   lag        → Port-channel / interfaz LAG (maestro)
 *   lag-member → puerto físico miembro de un LAG
 *   loopback   → interfaz loopback
 *   unknown    → no determinado
 */
class NetworkInterface
{
    /** @var array<int, array{ip: string, prefix: int}> */
    public array $ipAddresses = [];

    /** @var int[] VLANs permitidas en trunk (vacío = todas / no aplica) */
    public array $trunkAllowedVlans = [];

    /** @var HSRPGroup[] */
    public array $hsrpGroups = [];

    /** @var string[] IPs de helper-address (DHCP relay) */
    public array $helperAddresses = [];

    public function __construct(
        public string  $name,
        public string  $mode           = 'unknown',
        public ?string $description    = null,
        public bool    $shutdown        = false,
        public ?int    $accessVlan      = null,
        public ?int    $nativeVlan      = null,
        public ?int    $lagGroupId      = null,      // channel-group id
        public ?string $lagMode         = null,      // active | passive | on
        public bool    $stpPortfast     = false,
        public bool    $stpBpduguard    = false,
        public ?int    $stpCost         = null,
        public ?int    $stpPriority     = null,
        public bool    $dhcpSnooping    = false,
        public ?int    $macLimit        = null,

        // VRF
        public ?string $vrf            = null,   // ip vrf forwarding / vrf member

        // QoS — políticas aplicadas en esta interfaz
        public ?string $ingressPolicy  = null,   // service-policy input  PM-NAME
        public ?string $egressPolicy   = null,   // service-policy output PM-NAME

        // ACLs aplicadas en esta interfaz
        public ?string $ingressAcl     = null,   // ip access-group ACL-NAME in
        public ?string $egressAcl      = null,   // ip access-group ACL-NAME out
    ) {}

    // ─── Helpers ─────────────────────────────────────────────────

    public function isPhysical(): bool
    {
        return in_array($this->mode, ['access', 'trunk', 'routed', 'lag-member', 'unknown'], true)
            && ! str_starts_with(strtolower($this->name), 'vlan')
            && ! str_starts_with(strtolower($this->name), 'loopback')
            && ! str_starts_with(strtolower($this->name), 'port-channel');
    }

    public function isSVI(): bool
    {
        return $this->mode === 'svi'
            || str_starts_with(strtolower($this->name), 'vlan');
    }

    public function isLAGMaster(): bool
    {
        return $this->mode === 'lag'
            || str_starts_with(strtolower($this->name), 'port-channel');
    }

    public function hasLayer3(): bool
    {
        return ! empty($this->ipAddresses);
    }

    public function hasHSRP(): bool
    {
        return ! empty($this->hsrpGroups);
    }

    public function hasDHCPRelay(): bool
    {
        return ! empty($this->helperAddresses);
    }

    // ─── Serialización ───────────────────────────────────────────

    public function toArray(): array
    {
        return [
            'name'                => $this->name,
            'mode'                => $this->mode,
            'description'         => $this->description,
            'shutdown'            => $this->shutdown,
            'access_vlan'         => $this->accessVlan,
            'native_vlan'         => $this->nativeVlan,
            'trunk_allowed_vlans' => $this->trunkAllowedVlans,
            'ip_addresses'        => $this->ipAddresses,
            'lag_group_id'        => $this->lagGroupId,
            'lag_mode'            => $this->lagMode,
            'helper_addresses'    => $this->helperAddresses,
            'hsrp_groups'         => array_map(fn (HSRPGroup $g) => $g->toArray(), $this->hsrpGroups),
            'stp_portfast'        => $this->stpPortfast,
            'stp_bpduguard'       => $this->stpBpduguard,
            'stp_cost'            => $this->stpCost,
            'stp_priority'        => $this->stpPriority,
            'dhcp_snooping'       => $this->dhcpSnooping,
            'mac_limit'           => $this->macLimit,
            'vrf'                 => $this->vrf,
            'ingress_policy'      => $this->ingressPolicy,
            'egress_policy'       => $this->egressPolicy,
            'ingress_acl'         => $this->ingressAcl,
            'egress_acl'          => $this->egressAcl,
        ];
    }

    public static function fromArray(array $data): self
    {
        $iface = new self(
            name:          $data['name'],
            mode:          $data['mode']            ?? 'unknown',
            description:   $data['description']     ?? null,
            shutdown:      (bool) ($data['shutdown']  ?? false),
            accessVlan:    isset($data['access_vlan'])    ? (int) $data['access_vlan']    : null,
            nativeVlan:    isset($data['native_vlan'])    ? (int) $data['native_vlan']    : null,
            lagGroupId:    isset($data['lag_group_id'])   ? (int) $data['lag_group_id']   : null,
            lagMode:       $data['lag_mode']         ?? null,
            stpPortfast:   (bool) ($data['stp_portfast']  ?? false),
            stpBpduguard:  (bool) ($data['stp_bpduguard'] ?? false),
            stpCost:       isset($data['stp_cost'])       ? (int) $data['stp_cost']       : null,
            stpPriority:   isset($data['stp_priority'])   ? (int) $data['stp_priority']   : null,
            dhcpSnooping:  (bool) ($data['dhcp_snooping'] ?? false),
            macLimit:      isset($data['mac_limit'])      ? (int) $data['mac_limit']      : null,
            vrf:           $data['vrf']            ?? null,
            ingressPolicy: $data['ingress_policy'] ?? null,
            egressPolicy:  $data['egress_policy']  ?? null,
            ingressAcl:    $data['ingress_acl']    ?? null,
            egressAcl:     $data['egress_acl']     ?? null,
        );

        $iface->trunkAllowedVlans = array_map('intval', $data['trunk_allowed_vlans'] ?? []);
        $iface->ipAddresses       = $data['ip_addresses']     ?? [];
        $iface->helperAddresses   = $data['helper_addresses'] ?? [];
        $iface->hsrpGroups        = array_map(
            fn (array $g) => HSRPGroup::fromArray($g),
            $data['hsrp_groups'] ?? []
        );

        return $iface;
    }
}
