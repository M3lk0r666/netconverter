<?php

declare(strict_types=1);

namespace App\NetworkModel;

use App\NetworkModel\Entities\{
    VLAN,
    NetworkInterface,
    LAGGroup,
    STPConfig,
    Route,
    ServiceConfig,
    ManagementConfig,
    ACL,
    VRFConfig,
    QoSPolicy,
    QoSClassMap
};

/**
 * Modelo intermedio neutral del equipo de red.
 *
 * Representa la INTENCIÓN FUNCIONAL de una configuración,
 * independientemente del vendor origen.
 *
 * Este objeto es el input principal del LLM para la conversión:
 * en lugar de parsear sintaxis vendor-específica, el modelo recibe
 * un JSON estructurado con la semántica ya extraída.
 *
 * Flujo:
 *   rawConfig → Parser → NetworkDevice → LLM → configDestino
 */
class NetworkDevice
{
    /** @var VLAN[] */
    public array $vlans = [];

    /** @var NetworkInterface[] */
    public array $interfaces = [];

    /** @var LAGGroup[] */
    public array $lagGroups = [];

    /** @var Route[] */
    public array $routes = [];

    /** @var ServiceConfig[] */
    public array $services = [];

    /** @var ACL[] Listas de control de acceso */
    public array $acls = [];

    /** @var VRFConfig[] Instancias VRF definidas */
    public array $vrfs = [];

    /** @var QoSPolicy[] Policy-maps de QoS */
    public array $qosPolicies = [];

    /** @var QoSClassMap[] Class-maps de QoS */
    public array $classMaps = [];

    public function __construct(
        public string            $hostname        = '',
        public string            $detectedVendor  = '',   // slug: cisco-ios, extreme-exos...
        public string            $role            = 'access', // access|distribution|core|border|stack
        public ?STPConfig        $stp             = null,
        public ?ManagementConfig $management      = null,
        public ?string           $ospfRouterId    = null,
        public ?string           $ospfProcessId   = null,
        public ?int              $bgpAsn          = null,
    ) {}

    // ─── Feature Detection ────────────────────────────────────────

    /**
     * Detecta automáticamente las features activas en este dispositivo.
     * Los slugs devueltos corresponden a la tabla `features`.
     *
     * @return string[]
     */
    public function detectedFeatures(): array
    {
        $features = [];

        // Siempre hay VLANs si el equipo tiene al menos una
        if (! empty($this->vlans)) {
            $features[] = 'vlan';
        }

        // Analizar interfaces
        $hasAccess = false;
        $hasTrunk  = false;
        $hasSvi    = false;

        foreach ($this->interfaces as $iface) {
            match ($iface->mode) {
                'access'  => ($hasAccess = true),
                'trunk'   => ($hasTrunk = true),
                'svi'     => ($hasSvi = true),
                default   => null,
            };

            if ($iface->stpPortfast || $iface->stpBpduguard) {
                // no agrega feature, es parte de STP
            }
            if ($iface->hasHSRP()) {
                $features[] = 'vrrp'; // HSRP → VRRP en destino
            }
            if ($iface->hasDHCPRelay()) {
                $features[] = 'dhcp-relay';
            }
            if ($iface->hasLayer3() && $iface->isSVI()) {
                $features[] = 'svi';
            }
            if ($iface->macLimit !== null) {
                $features[] = 'port-security';
            }
        }

        if ($hasAccess) $features[] = 'port-access';
        if ($hasTrunk)  $features[] = 'port-trunk';

        // LAG / LACP
        if (! empty($this->lagGroups)) {
            $features[] = 'lacp';
        }

        // STP
        if ($this->stp !== null) {
            $features[] = $this->stp->isMSTP() ? 'stp-mstp' : 'stp-rstp';
        }

        // Routing
        foreach ($this->routes as $route) {
            match ($route->type) {
                'static', 'default' => ($features[] = 'routing-static'),
                'ospf'              => ($features[] = 'ospf'),
                'bgp'               => ($features[] = 'bgp'),
                default             => null,
            };
        }

        if ($this->ospfRouterId || $this->ospfProcessId) {
            $features[] = 'ospf';
        }

        if ($this->bgpAsn) {
            $features[] = 'bgp';
        }

        // Servicios
        foreach ($this->services as $svc) {
            match ($svc->type) {
                'snmp'   => ($features[] = 'snmp'),
                'ntp'    => ($features[] = 'ntp'),
                'syslog' => ($features[] = 'syslog'),
                'radius', 'tacacs', 'aaa' => ($features[] = 'aaa'),
                'ssh'    => ($features[] = 'ssh'),
                default  => null,
            };
        }

        // ACL
        if (! empty($this->acls)) {
            $features[] = 'acl';
        }

        // VRF
        if (! empty($this->vrfs)) {
            $features[] = 'vrf';
        }

        // QoS
        if (! empty($this->qosPolicies)) {
            $features[] = 'qos';
        }

        // Hostname/Management
        if ($this->hostname || $this->management) {
            $features[] = 'hostname';
        }

        return array_values(array_unique($features));
    }

    // ─── Role Detection ───────────────────────────────────────────

    /**
     * Infiere el rol del dispositivo por heurística post-parse.
     * Se puede sobreescribir manualmente si el usuario lo indica.
     */
    public function inferRole(): string
    {
        $hasOSPF    = $this->ospfRouterId || $this->ospfProcessId;
        $hasBGP     = $this->bgpAsn !== null;
        $hasRouting = $hasOSPF || $hasBGP || ! empty(array_filter(
            $this->routes,
            fn (Route $r) => ! in_array($r->type, ['static', 'default'], true)
        ));

        $hasVRRP = false;
        $accessCount = 0;
        $trunkCount  = 0;
        $hasMlag     = false;

        foreach ($this->interfaces as $iface) {
            if ($iface->hasHSRP()) $hasVRRP = true;
            if ($iface->mode === 'access') $accessCount++;
            if ($iface->mode === 'trunk')  $trunkCount++;
        }

        foreach ($this->lagGroups as $lag) {
            if ($lag->mlag) $hasMlag = true;
        }

        // Lógica de inferencia
        if ($hasMlag || ($hasRouting && $hasBGP)) {
            return 'core';
        }

        if ($hasVRRP || ($hasRouting && $hasOSPF)) {
            return $accessCount > 12 ? 'distribution' : 'core';
        }

        if ($accessCount > $trunkCount && $accessCount > 6) {
            // Muchos puertos de acceso → equipo de acceso
            return ! empty($this->lagGroups) && count($this->lagGroups) > 1 ? 'stack' : 'access';
        }

        if ($trunkCount > $accessCount) {
            return 'distribution';
        }

        return 'access';
    }

    // ─── Serialización ────────────────────────────────────────────

    public function toArray(): array
    {
        return [
            'hostname'         => $this->hostname,
            'detected_vendor'  => $this->detectedVendor,
            'role'             => $this->role,
            'features_detected'=> $this->detectedFeatures(),
            'vlans'            => array_map(fn (VLAN $v) => $v->toArray(), $this->vlans),
            'interfaces'       => array_map(fn (NetworkInterface $i) => $i->toArray(), $this->interfaces),
            'lag_groups'       => array_map(fn (LAGGroup $l) => $l->toArray(), $this->lagGroups),
            'stp'              => $this->stp?->toArray(),
            'routes'           => array_map(fn (Route $r) => $r->toArray(), $this->routes),
            'acls'             => array_map(fn (ACL $a) => $a->toArray(), $this->acls),
            'vrfs'             => array_map(fn (VRFConfig $v) => $v->toArray(), $this->vrfs),
            'class_maps'       => array_map(fn (QoSClassMap $c) => $c->toArray(), $this->classMaps),
            'qos_policies'     => array_map(fn (QoSPolicy $q) => $q->toArray(), $this->qosPolicies),
            'services'         => array_map(fn (ServiceConfig $s) => $s->toArray(), $this->services),
            'management'       => $this->management?->toArray(),
            'ospf_router_id'   => $this->ospfRouterId,
            'ospf_process_id'  => $this->ospfProcessId,
            'bgp_asn'          => $this->bgpAsn,
        ];
    }

    public function toJson(bool $pretty = false): string
    {
        return json_encode(
            $this->toArray(),
            ($pretty ? JSON_PRETTY_PRINT : 0) | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        );
    }

    public static function fromArray(array $data): self
    {
        $device = new self(
            hostname:       $data['hostname']        ?? '',
            detectedVendor: $data['detected_vendor'] ?? '',
            role:           $data['role']            ?? 'access',
            ospfRouterId:   $data['ospf_router_id']  ?? null,
            ospfProcessId:  $data['ospf_process_id'] ?? null,
            bgpAsn:         isset($data['bgp_asn'])  ? (int) $data['bgp_asn'] : null,
        );

        $device->vlans = array_map(
            fn (array $v) => VLAN::fromArray($v),
            $data['vlans'] ?? []
        );
        $device->interfaces = array_map(
            fn (array $i) => NetworkInterface::fromArray($i),
            $data['interfaces'] ?? []
        );
        $device->lagGroups = array_map(
            fn (array $l) => LAGGroup::fromArray($l),
            $data['lag_groups'] ?? []
        );
        $device->routes = array_map(
            fn (array $r) => Route::fromArray($r),
            $data['routes'] ?? []
        );
        $device->acls = array_map(
            fn (array $a) => ACL::fromArray($a),
            $data['acls'] ?? []
        );
        $device->vrfs = array_map(
            fn (array $v) => VRFConfig::fromArray($v),
            $data['vrfs'] ?? []
        );
        $device->classMaps = array_map(
            fn (array $c) => QoSClassMap::fromArray($c),
            $data['class_maps'] ?? []
        );
        $device->qosPolicies = array_map(
            fn (array $q) => QoSPolicy::fromArray($q),
            $data['qos_policies'] ?? []
        );
        $device->services = array_map(
            fn (array $s) => ServiceConfig::fromArray($s),
            $data['services'] ?? []
        );

        if (isset($data['stp'])) {
            $device->stp = STPConfig::fromArray($data['stp']);
        }
        if (isset($data['management'])) {
            $device->management = ManagementConfig::fromArray($data['management']);
        }

        return $device;
    }

    public static function fromJson(string $json): self
    {
        return static::fromArray(json_decode($json, true) ?? []);
    }

    // ─── Helpers de resumen ───────────────────────────────────────

    /**
     * Resumen compacto para mostrar en UI (radiografía del equipo).
     */
    public function summary(): array
    {
        $accessCount = count(array_filter($this->interfaces, fn ($i) => $i->mode === 'access'));
        $trunkCount  = count(array_filter($this->interfaces, fn ($i) => $i->mode === 'trunk'));
        $sviCount    = count(array_filter($this->interfaces, fn ($i) => $i->isSVI()));

        return [
            'hostname'        => $this->hostname,
            'role'            => $this->role,
            'vendor'          => $this->detectedVendor,
            'vlan_count'      => count($this->vlans),
            'access_ports'    => $accessCount,
            'trunk_ports'     => $trunkCount,
            'svi_count'       => $sviCount,
            'lag_groups'      => count($this->lagGroups),
            'routes'          => count($this->routes),
            'acl_count'       => count($this->acls),
            'vrf_count'       => count($this->vrfs),
            'qos_policy_count'=> count($this->qosPolicies),
            'features'        => $this->detectedFeatures(),
            'services'        => array_map(fn (ServiceConfig $s) => $s->type, $this->services),
            'has_ospf'        => $this->ospfRouterId !== null,
            'has_bgp'         => $this->bgpAsn !== null,
            'has_stp'         => $this->stp !== null,
            'has_acl'         => ! empty($this->acls),
            'has_vrf'         => ! empty($this->vrfs),
            'has_qos'         => ! empty($this->qosPolicies),
        ];
    }
}
