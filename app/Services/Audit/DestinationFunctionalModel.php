<?php

declare(strict_types=1);

namespace App\Services\Audit;

/**
 * Modelo funcional ligero extraído de la configuración destino.
 *
 * No contiene sintaxis del vendor — solo datos funcionales
 * comparables contra el NetworkDevice del origen.
 */
class DestinationFunctionalModel
{
    // ── VLANs ────────────────────────────────────────────────────
    /** vlanId → vlanName */
    public array   $vlans              = [];

    // ── SVIs ─────────────────────────────────────────────────────
    /** vlanName → IP/PREFIX */
    public array   $svisWithIp         = [];

    // ── Puertos ──────────────────────────────────────────────────
    /** vlanName → [ports] */
    public array   $accessPortsByVlan  = [];
    /** vlanName → [ports] */
    public array   $taggedPortsByVlan  = [];
    public int     $totalAccessPorts   = 0;
    public int     $totalTrunkPorts    = 0;

    // ── LAG ──────────────────────────────────────────────────────
    /** [['master' => '1', 'members' => ['1','2'], 'lacp' => true], ...] */
    public array   $lagGroups          = [];

    // ── STP ──────────────────────────────────────────────────────
    public bool    $stpEnabled         = false;
    public ?string $stpMode            = null;   // dot1w, mstp, dot1d, ...
    public ?string $mstpRegion         = null;

    // ── OSPF ─────────────────────────────────────────────────────
    public bool    $ospfEnabled        = false;
    public ?string $ospfRouterId       = null;
    public int     $ospfVlanCount      = 0;      // interfaces en OSPF

    // ── BGP ──────────────────────────────────────────────────────
    public bool    $bgpPresent         = false;
    public ?int    $bgpAsn             = null;

    // ── Rutas estáticas ──────────────────────────────────────────
    public int     $staticRouteCount   = 0;

    // ── DHCP Relay ───────────────────────────────────────────────
    public bool    $dhcpRelayEnabled   = false;
    public array   $dhcpRelayVlans     = [];

    // ── VRRP ─────────────────────────────────────────────────────
    public bool    $vrrpPresent        = false;
    public int     $vrrpGroupCount     = 0;

    // ── ACLs ─────────────────────────────────────────────────────
    public bool    $aclRestricted      = false;  // comentario de restricción presente
    public int     $aclPolicies        = 0;      // policy rules generadas

    // ── VRFs ─────────────────────────────────────────────────────
    public bool    $vrfRestricted      = false;  // comentario de restricción presente

    // ── Servicios ────────────────────────────────────────────────
    public bool    $snmpPresent        = false;
    public int     $snmpCommunities    = 0;

    public bool    $ntpPresent         = false;
    public int     $ntpServerCount     = 0;

    public bool    $syslogPresent      = false;
    public bool    $sshPresent         = false;

    public bool    $tacacsPresent      = false;
    public bool    $radiusPresent      = false;

    // ── Gestión / Seguridad ───────────────────────────────────────
    public ?string $managementIp       = null;
    public int     $localUserCount     = 0;
}
