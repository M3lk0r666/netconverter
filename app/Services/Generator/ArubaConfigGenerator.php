<?php

declare(strict_types=1);

namespace App\Services\Generator;

use App\NetworkModel\Entities\LAGGroup;
use App\NetworkModel\Entities\NetworkInterface;
use App\NetworkModel\Entities\ServiceConfig;
use App\NetworkModel\NetworkDevice;

/**
 * Generador determinista de configuración Aruba OS-CX.
 *
 * Filosofía idéntica a ExosConfigGenerator:
 *   - Trabaja sobre el modelo intermedio (NetworkDevice).
 *   - No traduce comandos literalmente.
 *   - Items sin equivalencia → comentario # PENDIENTE.
 *   - Restricciones críticas → comentario # RESTRICCIÓN.
 *   - Sintaxis siempre válida para Aruba OS-CX 10.x.
 *
 * Estructura de configuración Aruba OS-CX:
 *   - Sintaxis jerárquica/contextual similar a IOS XE.
 *   - Puertos físicos: 1/1/PORT (slot 1, módulo 1, puerto N).
 *   - VLANs: vlan VLAN_ID / name VLAN_NAME
 *   - Interfaces: interface 1/1/1 / vlan access N / vlan trunk allowed X,Y
 *   - SVIs: interface vlan N / ip address IP/PREFIX / active
 *   - OSPF: router ospf PROC / router-id X / area A
 *   - VRRP: inside interface vlan block
 */
class ArubaConfigGenerator implements ConfigGeneratorInterface
{
    private const TARGET_VENDOR = 'aruba-os-cx';

    // ─── Interfaz pública ─────────────────────────────────────────

    public function canGenerate(string $targetVendorSlug): bool
    {
        return $targetVendorSlug === self::TARGET_VENDOR;
    }

    public function targetVendor(): string
    {
        return self::TARGET_VENDOR;
    }

    public function generate(NetworkDevice $device, array $context = []): GenerationResult
    {
        $sections          = [];
        $generatedFeatures = [];
        $pendingFeatures   = [];
        $blockedFeatures   = [];
        $warnings          = [];

        $portMap   = $this->buildPortMap($device);
        $vlanNames = $this->buildVlanNameMap($device);

        // Sección 1: Cabecera
        $sections[] = $this->sectionHeader($device);

        // Sección 2: Sistema
        [$s, $f] = $this->generateSystem($device);
        if ($s) { $sections[] = $s; $generatedFeatures = array_merge($generatedFeatures, $f); }

        // Sección 3: VLANs
        [$s, $f] = $this->generateVlans($device, $vlanNames);
        if ($s) { $sections[] = $s; $generatedFeatures = array_merge($generatedFeatures, $f); }

        // Sección 4: LAG
        [$s, $f, $w] = $this->generateLag($device, $portMap);
        if ($s) { $sections[] = $s; $generatedFeatures = array_merge($generatedFeatures, $f); $warnings = array_merge($warnings, $w); }

        // Sección 5: Interfaces físicas
        [$s, $f, $w] = $this->generatePhysicalInterfaces($device, $portMap);
        if ($s) { $sections[] = $s; $generatedFeatures = array_merge($generatedFeatures, $f); $warnings = array_merge($warnings, $w); }

        // Sección 6: SVIs (interface vlan)
        [$s, $f, $w] = $this->generateSvis($device);
        if ($s) { $sections[] = $s; $generatedFeatures = array_merge($generatedFeatures, $f); $warnings = array_merge($warnings, $w); }

        // Sección 7: OSPF
        [$s, $f, $w] = $this->generateOspf($device);
        if ($s) { $sections[] = $s; $generatedFeatures = array_merge($generatedFeatures, $f); $warnings = array_merge($warnings, $w); }

        // Sección 8: Rutas estáticas
        [$s, $f] = $this->generateStaticRoutes($device);
        if ($s) { $sections[] = $s; $generatedFeatures = array_merge($generatedFeatures, $f); }

        // Sección 9: Servicios
        [$s, $f, $w] = $this->generateServices($device);
        if ($s) { $sections[] = $s; $generatedFeatures = array_merge($generatedFeatures, $f); $warnings = array_merge($warnings, $w); }

        // Sección 10: AAA
        [$s, $f] = $this->generateAaa($device);
        if ($s) { $sections[] = $s; $generatedFeatures = array_merge($generatedFeatures, $f); }

        // Sección 11: Restricciones
        [$s, $blocked, $pending] = $this->generateRestrictions($device, $context);
        if ($s) { $sections[] = $s; }
        $blockedFeatures = array_merge($blockedFeatures, $blocked);
        $pendingFeatures = array_merge($pendingFeatures, $pending);

        $total    = count($generatedFeatures) + count($pendingFeatures) + count($blockedFeatures);
        $coverage = $total > 0 ? round(count($generatedFeatures) / $total * 100, 1) : 100.0;
        $config   = implode("\n\n", array_filter($sections));

        return new GenerationResult(
            config:            $config,
            vendor:            self::TARGET_VENDOR,
            generatedFeatures: array_unique($generatedFeatures),
            pendingFeatures:   $pendingFeatures,
            blockedFeatures:   $blockedFeatures,
            warnings:          $warnings,
            coveragePercent:   $coverage,
            portMap:           $portMap,
        );
    }

    // ─── Secciones ────────────────────────────────────────────────

    private function sectionHeader(NetworkDevice $device): string
    {
        $ts   = date('Y-m-d H:i:s');
        $host = $device->hostname ?: 'unknown';
        return implode("\n", [
            '!',
            '! Configuración generada por NetConverter',
            "! Origen  : {$device->detectedVendor} — {$host}",
            '! Destino : Aruba Networks OS-CX',
            "! Fecha   : {$ts}",
            '!',
            '! IMPORTANTE: Verificar numeración de puertos (formato 1/1/PORT).',
            '!',
        ]);
    }

    /** @return array{string, string[]} */
    private function generateSystem(NetworkDevice $device): array
    {
        $lines    = [];
        $features = [];

        if ($device->hostname !== '') {
            $lines[]    = "hostname {$device->hostname}";
            $features[] = 'hostname';
        }

        $mgmt = $device->management;
        if ($mgmt?->domainName) {
            $lines[]    = "ip dns domain-name {$mgmt->domainName}";
            $features[] = 'domain-name';
        }

        if ($mgmt && ! empty($mgmt->dnsServers)) {
            foreach ($mgmt->dnsServers as $dns) {
                $lines[] = "ip dns server-address {$dns}";
            }
            $features[] = 'dns';
        }

        return [implode("\n", $lines), $features];
    }

    /** @return array{string, string[]} */
    private function generateVlans(NetworkDevice $device, array $vlanNames): array
    {
        if (empty($device->vlans)) {
            return ['', []];
        }

        $lines   = [];
        $skipIds = [1]; // VLAN 1 ya existe

        foreach ($device->vlans as $vlan) {
            if (in_array($vlan->id, $skipIds, true) || ! $vlan->active) {
                continue;
            }
            $name = $vlanNames[$vlan->id] ?? "VLAN{$vlan->id}";
            $lines[] = "vlan {$vlan->id}";
            $lines[] = "    name {$name}";
            if ($vlan->description) {
                $lines[] = "    description \"{$vlan->description}\"";
            }
            $lines[] = '!';
        }

        return [implode("\n", $lines), ['vlans']];
    }

    /** @return array{string, string[], string[]} */
    private function generateLag(NetworkDevice $device, array $portMap): array
    {
        if (empty($device->lagGroups)) {
            return ['', [], []];
        }

        $lines    = [];
        $features = [];
        $warnings = [];

        foreach ($device->lagGroups as $lag) {
            /** @var LAGGroup $lag */
            if (empty($lag->members)) {
                continue;
            }

            $lines[] = "interface lag {$lag->id}";
            $lines[] = '    no shutdown';

            $lacpMode = match ($lag->mode) {
                'lacp-active'  => 'active',
                'lacp-passive' => 'passive',
                default        => 'active',
            };
            $lines[] = "    lacp mode {$lacpMode}";

            if ($lag->description) {
                $lines[] = "    description \"{$lag->description}\"";
            }

            if ($lag->mlag) {
                $lines[] = '    multi-chassis';
                $warnings[] = "LAG {$lag->id} tiene MLAG — revisar configuración VSX con peer";
            }

            $lines[] = '!';

            // Configurar interfaces miembro
            foreach ($lag->members as $member) {
                $port    = $portMap[$member] ?? $this->translatePort($member);
                $lines[] = "interface {$port}";
                $lines[] = '    no shutdown';
                $lines[] = "    lag {$lag->id}";
                $lines[] = '!';
            }

            $features[] = 'lacp';
        }

        return [implode("\n", $lines), $features, $warnings];
    }

    /** @return array{string, string[], string[]} */
    private function generatePhysicalInterfaces(NetworkDevice $device, array $portMap): array
    {
        $lines    = [];
        $features = [];
        $warnings = [];

        foreach ($device->interfaces as $iface) {
            // Saltar SVIs, loopbacks, miembros de LAG, Port-channel
            if ($iface->isSVI() || $iface->isLoopback()) {
                continue;
            }
            if ($iface->lagGroupId !== null) {
                continue; // miembro de LAG — ya configurado arriba
            }
            if ($this->isPortChannel($iface->name)) {
                continue; // LAG master — configurado en generateLag
            }
            if (! $iface->isPhysical()) {
                continue;
            }

            $port    = $portMap[$iface->name] ?? $this->translatePort($iface->name);
            $lines[] = "interface {$port}";

            if ($iface->description) {
                $lines[] = "    description \"{$iface->description}\"";
            }

            if ($iface->shutdown) {
                $lines[] = '    shutdown';
            } else {
                $lines[] = '    no shutdown';
            }

            switch ($iface->mode) {
                case 'access':
                    $vid     = $iface->accessVlan ?? 1;
                    $lines[] = "    vlan access {$vid}";
                    break;

                case 'trunk':
                    $allowed = $iface->trunkAllowedVlans;
                    $native  = $iface->nativeVlan ?? 1;

                    $lines[] = "    vlan trunk native {$native}";
                    if (! empty($allowed)) {
                        $lines[] = '    vlan trunk allowed ' . implode(',', $allowed);
                    } else {
                        $lines[] = '    vlan trunk allowed all';
                    }
                    break;

                case 'routed':
                    if (! empty($iface->ipAddresses)) {
                        $lines[] = '    no switchport';
                        foreach ($iface->ipAddresses as $ipEntry) {
                            [$ip, $prefix] = $this->splitCidr((string) $ipEntry);
                            if ($ip) {
                                $lines[] = "    ip address {$ip}/{$prefix}";
                            }
                        }
                    }
                    break;
            }

            if ($iface->stpPortfast) {
                $lines[] = '    spanning-tree port-type admin-edge';
            }

            if ($iface->stpBpduguard) {
                $lines[] = '    spanning-tree bpdu-guard';
            }

            $lines[] = '!';

            $features[] = 'port-config';
        }

        return [empty($lines) ? '' : implode("\n", $lines), array_unique($features), $warnings];
    }

    /** @return array{string, string[], string[]} */
    private function generateSvis(NetworkDevice $device): array
    {
        $lines    = [];
        $features = [];
        $warnings = [];

        $svis = array_filter(
            $device->interfaces,
            fn (NetworkInterface $i) => $i->isSVI()
        );

        if (empty($svis)) {
            return ['', [], []];
        }

        foreach ($svis as $iface) {
            $vlanId = $this->extractVlanIdFromSvi($iface->name);
            if ($vlanId === null) {
                $warnings[] = "No se pudo extraer VLAN ID de: {$iface->name}";
                continue;
            }

            $lines[] = "interface vlan {$vlanId}";

            if ($iface->description) {
                $lines[] = "    description \"{$iface->description}\"";
            }

            foreach ($iface->ipAddresses as $ipEntry) {
                [$ip, $prefix] = $this->splitCidr((string) $ipEntry);
                if ($ip) {
                    $lines[] = "    ip address {$ip}/{$prefix}";
                }
            }

            // DHCP relay
            foreach ($iface->helperAddresses as $helper) {
                $lines[] = "    ip helper-address {$helper}";
            }

            // VRRP (desde grupos HSRP/VRRP)
            foreach ($iface->hsrpGroups as $group) {
                $lines[] = "    vrrp {$group->groupId}";
                $lines[] = "        address {$group->virtualIp}";
                if ($group->priority !== 100) {
                    $lines[] = "        priority {$group->priority}";
                }
                if ($group->preempt) {
                    $lines[] = '        preempt';
                }
                $lines[] = '        exit';

                if ($group->protocol === 'hsrp') {
                    $warnings[] = "HSRP grupo {$group->groupId} en {$iface->name} → convertido a VRRP";
                }
                $features[] = 'vrrp';
            }

            if (! $iface->shutdown) {
                $lines[] = '    active';
            }

            $lines[]    = '!';
            $features[] = 'svi';
        }

        return [implode("\n", $lines), array_unique($features), $warnings];
    }

    /** @return array{string, string[], string[]} */
    private function generateOspf(NetworkDevice $device): array
    {
        $hasOspf    = $device->ospfRouterId !== null || $device->ospfProcessId !== null;
        $ospfRoutes = array_filter($device->routes, fn ($r) => $r->type === 'ospf');

        if (! $hasOspf && empty($ospfRoutes)) {
            return ['', [], []];
        }

        $lines    = [];
        $warnings = [];
        $pid      = $device->ospfProcessId ?? '1';

        $lines[] = "router ospf {$pid}";

        if ($device->ospfRouterId) {
            $lines[] = "    router-id {$device->ospfRouterId}";
        }

        // Áreas desde network statements
        $areas = [];
        foreach ($ospfRoutes as $route) {
            $area           = str_replace('area:', '', (string) ($route->tag ?? 'area:0.0.0.0'));
            $areas[$area]   = true;
        }

        foreach (array_keys($areas) as $area) {
            $lines[] = "    area {$area}";
        }

        if (empty($areas)) {
            $lines[]    = '    area 0.0.0.0';
            $warnings[] = 'Área OSPF no detectada — asignada 0.0.0.0 por defecto';
        }

        $lines[] = '!';

        // OSPF por interfaz SVI
        $l3Ifaces = array_filter(
            $device->interfaces,
            fn (NetworkInterface $i) => $i->isSVI() && $i->hasLayer3()
        );

        $primaryArea = array_key_first($areas) ?? '0.0.0.0';

        foreach ($l3Ifaces as $iface) {
            $vlanId  = $this->extractVlanIdFromSvi($iface->name);
            if ($vlanId === null) {
                continue;
            }
            $lines[] = "interface vlan {$vlanId}";
            $lines[] = "    ip ospf {$pid} area {$primaryArea}";
            $lines[] = '!';
        }

        if (count($areas) > 1) {
            $warnings[] = 'OSPF multi-área: verificar asignación de interfaces por área';
        }

        return [implode("\n", $lines), ['ospf'], $warnings];
    }

    /** @return array{string, string[]} */
    private function generateStaticRoutes(NetworkDevice $device): array
    {
        $statics = array_filter($device->routes, fn ($r) => $r->type === 'static');

        if (empty($statics)) {
            return ['', []];
        }

        $lines = [];
        foreach ($statics as $route) {
            if ($route->nextHop) {
                $lines[] = "ip route {$route->toCidr()} {$route->nextHop}";
            }
        }

        return [implode("\n", $lines), ['static-routing']];
    }

    /** @return array{string, string[], string[]} */
    private function generateServices(NetworkDevice $device): array
    {
        $lines    = [];
        $features = [];
        $warnings = [];

        foreach ($device->services as $svc) {
            /** @var ServiceConfig $svc */
            switch ($svc->type) {

                case 'snmp':
                    $cfg = $svc->config;
                    foreach ($cfg['communities'] ?? [] as $comm) {
                        $name   = $comm['name'] ?? 'public';
                        $access = strtolower($comm['access'] ?? 'ro');
                        $mode   = ($access === 'rw' || $access === 'readwrite') ? 'rw' : 'ro';
                        $lines[] = "snmp-server community {$name} {$mode}";
                    }
                    if (! empty($cfg['contact'])) {
                        $lines[] = "snmp-server contact \"{$cfg['contact']}\"";
                    }
                    if (! empty($cfg['location'])) {
                        $lines[] = "snmp-server location \"{$cfg['location']}\"";
                    }
                    foreach ($cfg['trapReceivers'] ?? [] as $trap) {
                        if (! empty($trap['ip'])) {
                            $comm    = $trap['community'] ?? 'public';
                            $lines[] = "snmp-server host {$trap['ip']} trap version 2c {$comm}";
                        }
                    }
                    $features[] = 'snmp';
                    break;

                case 'ntp':
                    foreach ($svc->config['servers'] ?? [] as $srv) {
                        $lines[] = "ntp server {$srv}";
                    }
                    $features[] = 'ntp';
                    break;

                case 'syslog':
                    foreach ($svc->config['hosts'] ?? [] as $host) {
                        $severity = $svc->config['level'] ?? 'informational';
                        $lines[]  = "logging {$host} severity {$severity}";
                    }
                    $features[] = 'syslog';
                    break;
            }
        }

        return [empty($lines) ? '' : implode("\n", $lines), $features, $warnings];
    }

    /** @return array{string, string[]} */
    private function generateAaa(NetworkDevice $device): array
    {
        $lines    = [];
        $features = [];

        // SSH
        $sshSvc = $this->findService($device, 'ssh');
        if ($sshSvc) {
            $lines[]    = 'ssh server vrf default';
            $features[] = 'ssh';
        }

        // Usuarios locales
        $mgmt = $device->management;
        if ($mgmt && ! empty($mgmt->localUsers)) {
            foreach ($mgmt->localUsers as $user) {
                $username  = $user['username'] ?? $user['name'] ?? '';
                $privilege = (int) ($user['privilege'] ?? 1);
                $role      = $privilege >= 15 ? 'administrators' : 'operators';
                if ($username !== '') {
                    $lines[]    = "user {$username} group {$role}";
                    $features[] = 'local-users';
                }
            }
        }

        // TACACS+
        foreach ($device->services as $svc) {
            if ($svc->type !== 'tacacs') {
                continue;
            }
            foreach ($svc->config['servers'] ?? [] as $srv) {
                $ip   = $srv['ip']   ?? '';
                $key  = $srv['key']  ?? '';
                $port = $srv['port'] ?? 49;
                if ($ip !== '') {
                    $lines[]    = "tacacs-server host {$ip} key \"{$key}\" port {$port}";
                    $features[] = 'tacacs';
                }
            }
        }

        // RADIUS
        foreach ($device->services as $svc) {
            if ($svc->type !== 'radius') {
                continue;
            }
            foreach ($svc->config['servers'] ?? [] as $srv) {
                $ip   = $srv['ip']   ?? '';
                $key  = $srv['key']  ?? '';
                $port = $srv['port'] ?? 1812;
                if ($ip !== '') {
                    $lines[]    = "radius-server host {$ip} key \"{$key}\" auth-port {$port}";
                    $features[] = 'radius';
                }
            }
        }

        return [empty($lines) ? '' : implode("\n", $lines), $features];
    }

    /** @return array{string, array, array} */
    private function generateRestrictions(NetworkDevice $device, array $context): array
    {
        $lines   = [];
        $blocked = [];
        $pending = [];

        if (! empty($device->acls)) {
            $lines[] = '!';
            $lines[] = '! RESTRICCIÓN: ACL';
            $lines[] = '! La sintaxis ACL de Aruba OS-CX difiere de Cisco.';
            $lines[] = '! Las siguientes ACLs requieren adaptación manual:';
            foreach ($device->acls as $acl) {
                $lines[] = "!   - {$acl->name} ({$acl->type})";
            }
            $lines[] = '!';
            $blocked['acl'] = 'Sintaxis ACL diferente en Aruba OS-CX — requiere adaptación manual.';
        }

        if (! empty($device->vrfs)) {
            $vrfNonMgmt = array_filter($device->vrfs, fn ($v) => ! $v->isMgmtVrf());
            if (! empty($vrfNonMgmt)) {
                $lines[] = '!';
                $lines[] = '! PENDIENTE: VRF';
                $lines[] = '! Aruba OS-CX soporta VRFs (soporte parcial según plataforma).';
                $lines[] = '! Los siguientes VRFs requieren verificación:';
                foreach ($vrfNonMgmt as $vrf) {
                    $lines[] = "!   - vrf {$vrf->name}";
                }
                $lines[] = '!';
                $pending['vrf'] = 'VRF con soporte parcial en Aruba OS-CX — verificar plataforma.';
            }
        }

        if ($device->bgpAsn !== null) {
            $lines[] = '!';
            $lines[] = "! PENDIENTE: BGP AS {$device->bgpAsn}";
            $lines[] = '! Aruba OS-CX soporta BGP — configurar según documentación de la plataforma:';
            $lines[] = "! router bgp {$device->bgpAsn}";
            $lines[] = '!';
            $pending['bgp'] = "BGP AS {$device->bgpAsn} — verificar soporte en plataforma Aruba OS-CX.";
        }

        if (! empty($device->qosPolicies)) {
            $lines[] = '!';
            $lines[] = '! PENDIENTE: QoS';
            $lines[] = '! Aruba OS-CX usa QoS DSCP/802.1p (similar a Cisco pero sintaxis diferente).';
            $lines[] = '!';
            $pending['qos'] = 'QoS requiere adaptación manual a sintaxis Aruba OS-CX.';
        }

        return [empty($lines) ? '' : implode("\n", $lines), $blocked, $pending];
    }

    // ─── Helpers ──────────────────────────────────────────────────

    /**
     * Traduce nombre de puerto IOS a formato Aruba OS-CX (1/1/PORT).
     */
    public function translatePort(string $iosPort): string
    {
        $port = preg_replace('/\s+/', '', $iosPort);

        // 3 niveles: Gi1/0/24 → 1/1/24
        if (preg_match(
            '/^(?:Gi|GigabitEthernet|Te|TenGigabitEthernet|Fa|FastEthernet)(\d+)\/(\d+)\/(\d+)$/i',
            $port, $m
        )) {
            return "1/1/{$m[3]}";
        }

        // 2 niveles: Gi0/24 → 1/1/24
        if (preg_match(
            '/^(?:Gi|GigabitEthernet|Te|TenGigabitEthernet|Fa|FastEthernet)\d+\/(\d+)$/i',
            $port, $m
        )) {
            return "1/1/{$m[1]}";
        }

        if (preg_match('/(\d+)$/', $port, $m)) {
            return "1/1/{$m[1]}";
        }

        return $port;
    }

    private function buildPortMap(NetworkDevice $device): array
    {
        $map = [];
        foreach ($device->interfaces as $iface) {
            if ($iface->isPhysical()) {
                $map[$iface->name] = $this->translatePort($iface->name);
            }
        }
        foreach ($device->lagGroups as $lag) {
            foreach ($lag->members as $m) {
                $map[$m] ??= $this->translatePort($m);
            }
        }
        return $map;
    }

    private function buildVlanNameMap(NetworkDevice $device): array
    {
        $map = [];
        foreach ($device->vlans as $vlan) {
            $map[$vlan->id] = $vlan->name !== '' ? $vlan->name : "VLAN{$vlan->id}";
        }
        return $map;
    }

    private function extractVlanIdFromSvi(string $name): ?int
    {
        if (preg_match('/vlan\s*(\d+)/i', $name, $m)) {
            return (int) $m[1];
        }
        return null;
    }

    private function splitCidr(string $entry): array
    {
        $entry = trim($entry);
        if (str_contains($entry, '/')) {
            [$ip, $prefix] = explode('/', $entry, 2);
            if (str_contains($prefix, '.')) {
                $prefix = (string) strlen(rtrim(decbin(ip2long($prefix)), '0'));
            }
            return [trim($ip), trim($prefix)];
        }
        if (filter_var($entry, FILTER_VALIDATE_IP)) {
            return [$entry, '32'];
        }
        return [null, null];
    }

    private function isPortChannel(string $name): bool
    {
        return (bool) preg_match('/Port-channel\d+/i', $name);
    }

    private function findService(NetworkDevice $device, string $type): ?ServiceConfig
    {
        foreach ($device->services as $svc) {
            if ($svc->type === $type) {
                return $svc;
            }
        }
        return null;
    }
}
