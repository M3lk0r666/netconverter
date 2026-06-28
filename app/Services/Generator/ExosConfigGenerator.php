<?php

declare(strict_types=1);

namespace App\Services\Generator;

use App\NetworkModel\Entities\LAGGroup;
use App\NetworkModel\Entities\NetworkInterface;
use App\NetworkModel\Entities\ServiceConfig;
use App\NetworkModel\Entities\VLAN;
use App\NetworkModel\NetworkDevice;

/**
 * Generador determinista de configuración Extreme EXOS.
 *
 * Filosofía:
 *   - Trabaja exclusivamente sobre el modelo intermedio (NetworkDevice).
 *   - No traduce comandos literalmente — interpreta la intención funcional.
 *   - Si una feature no tiene equivalencia EXOS → comentario # PENDIENTE.
 *   - Si hay restricción crítica → comentario # RESTRICCIÓN.
 *   - Salida siempre es sintácticamente correcta para EXOS 30.x+.
 *
 * Orden de generación (EXOS es sensible al orden):
 *   1. Cabecera y sistema
 *   2. Creación de VLANs
 *   3. Asignación de IP a VLANs (SVIs)
 *   4. DHCP Relay
 *   5. LAG / Link Aggregation
 *   6. Asignación de puertos a VLANs (VLAN-centric)
 *   7. STP
 *   8. VRRP (desde grupos HSRP/VRRP en interfaces SVI)
 *   9. OSPF
 *  10. Rutas estáticas
 *  11. Servicios (SNMP, NTP/SNTP, Syslog)
 *  12. AAA (TACACS+, RADIUS, usuarios locales, SSH)
 *  13. Restricciones y pendientes (ACL, VRF, BGP, QoS)
 */
class ExosConfigGenerator implements ConfigGeneratorInterface
{
    private const TARGET_VENDOR = 'extreme-exos';

    /** Vocabulario STP: modos IOS → equivalentes EXOS */
    private const STP_MODE_MAP = [
        'pvst'      => 'dot1d',
        'rapid-pvst'=> 'dot1w',
        'rstp'      => 'dot1w',
        'mstp'      => 'mstp',
    ];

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

        // Pre-computar mapa de puertos (origen IOS → destino EXOS)
        $portMap = $this->buildPortMap($device);

        // Pre-computar mapa VLAN id → VLAN name (slug EXOS-friendly)
        $vlanNames = $this->buildVlanNameMap($device);

        // ─── Sección 1: Cabecera ──────────────────────────────────
        $sections[] = $this->sectionHeader($device);

        // ─── Sección 2: Sistema ───────────────────────────────────
        [$sysSection, $sysFeatures] = $this->generateSystem($device);
        if ($sysSection !== '') {
            $sections[]        = $sysSection;
            $generatedFeatures = array_merge($generatedFeatures, $sysFeatures);
        }

        // ─── Sección 3: VLANs ────────────────────────────────────
        [$vlanSection, $vlanFeatures] = $this->generateVlans($device, $vlanNames);
        if ($vlanSection !== '') {
            $sections[]        = $vlanSection;
            $generatedFeatures = array_merge($generatedFeatures, $vlanFeatures);
        }

        // ─── Sección 4: IP en VLANs (SVIs) ───────────────────────
        [$sviSection, $sviFeatures, $sviWarns] = $this->generateSvis($device, $vlanNames);
        if ($sviSection !== '') {
            $sections[]        = $sviSection;
            $generatedFeatures = array_merge($generatedFeatures, $sviFeatures);
            $warnings          = array_merge($warnings, $sviWarns);
        }

        // ─── Sección 5: DHCP Relay ───────────────────────────────
        [$dhcpSection, $dhcpFeatures] = $this->generateDhcpRelay($device, $vlanNames);
        if ($dhcpSection !== '') {
            $sections[]        = $dhcpSection;
            $generatedFeatures = array_merge($generatedFeatures, $dhcpFeatures);
        }

        // ─── Sección 6: LAG / Link Aggregation ───────────────────
        [$lagSection, $lagFeatures, $lagWarns] = $this->generateLag($device, $portMap);
        if ($lagSection !== '') {
            $sections[]        = $lagSection;
            $generatedFeatures = array_merge($generatedFeatures, $lagFeatures);
            $warnings          = array_merge($warnings, $lagWarns);
        }

        // ─── Sección 7: Asignación puertos → VLANs ───────────────
        [$portSection, $portFeatures, $portWarns] = $this->generatePortVlanAssignment(
            $device, $portMap, $vlanNames
        );
        if ($portSection !== '') {
            $sections[]        = $portSection;
            $generatedFeatures = array_merge($generatedFeatures, $portFeatures);
            $warnings          = array_merge($warnings, $portWarns);
        }

        // ─── Sección 8: STP ──────────────────────────────────────
        [$stpSection, $stpFeatures, $stpWarns] = $this->generateStp($device, $vlanNames);
        if ($stpSection !== '') {
            $sections[]        = $stpSection;
            $generatedFeatures = array_merge($generatedFeatures, $stpFeatures);
            $warnings          = array_merge($warnings, $stpWarns);
        }

        // ─── Sección 9: VRRP ─────────────────────────────────────
        [$vrrpSection, $vrrpFeatures, $vrrpWarns] = $this->generateVrrp($device, $vlanNames);
        if ($vrrpSection !== '') {
            $sections[]        = $vrrpSection;
            $generatedFeatures = array_merge($generatedFeatures, $vrrpFeatures);
            $warnings          = array_merge($warnings, $vrrpWarns);
        }

        // ─── Sección 10: OSPF ────────────────────────────────────
        [$ospfSection, $ospfFeatures, $ospfWarns] = $this->generateOspf($device, $vlanNames);
        if ($ospfSection !== '') {
            $sections[]        = $ospfSection;
            $generatedFeatures = array_merge($generatedFeatures, $ospfFeatures);
            $warnings          = array_merge($warnings, $ospfWarns);
        }

        // ─── Sección 11: Rutas estáticas ─────────────────────────
        [$routeSection, $routeFeatures] = $this->generateStaticRoutes($device);
        if ($routeSection !== '') {
            $sections[]        = $routeSection;
            $generatedFeatures = array_merge($generatedFeatures, $routeFeatures);
        }

        // ─── Sección 12: Servicios ───────────────────────────────
        [$svcSection, $svcFeatures, $svcWarns] = $this->generateServices($device);
        if ($svcSection !== '') {
            $sections[]        = $svcSection;
            $generatedFeatures = array_merge($generatedFeatures, $svcFeatures);
            $warnings          = array_merge($warnings, $svcWarns);
        }

        // ─── Sección 13: AAA ─────────────────────────────────────
        [$aaaSection, $aaaFeatures] = $this->generateAaa($device);
        if ($aaaSection !== '') {
            $sections[]        = $aaaSection;
            $generatedFeatures = array_merge($generatedFeatures, $aaaFeatures);
        }

        // ─── Sección 14: Restricciones y pendientes ───────────────
        [$restrictSection, $blocked, $pending] = $this->generateRestrictions($device, $context);
        if ($restrictSection !== '') {
            $sections[] = $restrictSection;
        }
        $blockedFeatures = array_merge($blockedFeatures, $blocked);
        $pendingFeatures = array_merge($pendingFeatures, $pending);

        // ─── Calcular cobertura ───────────────────────────────────
        $totalFeatures   = count($generatedFeatures) + count($pendingFeatures) + count($blockedFeatures);
        $coveragePercent = $totalFeatures > 0
            ? round(count($generatedFeatures) / $totalFeatures * 100, 1)
            : 100.0;

        $config = implode("\n\n", array_filter($sections, fn ($s) => $s !== ''));

        return new GenerationResult(
            config:            $config,
            vendor:            self::TARGET_VENDOR,
            generatedFeatures: array_unique($generatedFeatures),
            pendingFeatures:   $pendingFeatures,
            blockedFeatures:   $blockedFeatures,
            warnings:          $warnings,
            coveragePercent:   $coveragePercent,
            portMap:           $portMap,
        );
    }

    // ─── Secciones de generación ──────────────────────────────────

    private function sectionHeader(NetworkDevice $device): string
    {
        $ts   = date('Y-m-d H:i:s');
        $host = $device->hostname ?: 'unknown';
        return implode("\n", [
            '#',
            "# Configuración generada por NetConverter",
            "# Origen  : {$device->detectedVendor} — {$host}",
            "# Destino : Extreme Networks EXOS",
            "# Fecha   : {$ts}",
            '#',
            '# IMPORTANTE: Verificar numeración de puertos contra el hardware real.',
            '# Los números de puerto son estimados a partir del nombre IOS.',
            '#',
        ]);
    }

    /** @return array{string, string[]} */
    private function generateSystem(NetworkDevice $device): array
    {
        $lines    = [];
        $features = [];

        $lines[] = '# ── Sistema ──────────────────────────────────────────────────';

        if ($device->hostname !== '') {
            $lines[]    = "configure sys-name \"{$device->hostname}\"";
            $features[] = 'hostname';
        }

        $mgmt = $device->management;
        if ($mgmt && $mgmt->domainName) {
            $lines[]    = "configure dns-client default-domain {$mgmt->domainName}";
            $features[] = 'domain-name';
        }

        if ($mgmt && ! empty($mgmt->dnsServers)) {
            foreach ($mgmt->dnsServers as $dns) {
                $lines[] = "configure dns-client add name-server {$dns}";
            }
            $features[] = 'dns';
        }

        // Gestión: IP de la VLAN de gestión (interfaces Vlan con IP fuera de otros contextos)
        $mgmtIface = $this->findManagementInterface($device);
        if ($mgmtIface && ! empty($mgmtIface->ipAddresses)) {
            [$ip, $prefix] = $this->splitCidr((string) ($mgmtIface->ipAddresses[0] ?? ''));
            if ($ip) {
                $lines[]    = "configure vlan Mgmt ipaddress {$ip}/{$prefix}";
                $lines[]    = "enable ipforwarding vlan Mgmt";
                $features[] = 'management-ip';
            }
        }

        return [implode("\n", $lines), $features];
    }

    /** @return array{string, string[]} */
    private function generateVlans(NetworkDevice $device, array $vlanNames): array
    {
        if (empty($device->vlans)) {
            return ['', []];
        }

        $lines    = [];
        $lines[]  = '# ── VLANs ────────────────────────────────────────────────────';

        // EXOS ya tiene Default (1) y Mgmt — no recrearlas
        $skipIds = [1];

        foreach ($device->vlans as $vlan) {
            /** @var VLAN $vlan */
            if (in_array($vlan->id, $skipIds, true) || ! $vlan->active) {
                continue;
            }
            $name    = $vlanNames[$vlan->id] ?? "VLAN{$vlan->id}";
            $lines[] = "create vlan \"{$name}\" tag {$vlan->id}";

            if ($vlan->description) {
                $lines[] = "configure vlan \"{$name}\" description \"{$vlan->description}\"";
            }
        }

        return [implode("\n", $lines), ['vlans']];
    }

    /** @return array{string, string[], string[]} */
    private function generateSvis(NetworkDevice $device, array $vlanNames): array
    {
        $lines    = [];
        $features = [];
        $warnings = [];

        $svis = array_filter(
            $device->interfaces,
            fn (NetworkInterface $i) => $i->isSVI() && $i->hasLayer3()
        );

        if (empty($svis)) {
            return ['', [], []];
        }

        $lines[] = '# ── IP en VLANs (SVIs) ──────────────────────────────────────';

        foreach ($svis as $iface) {
            $vlanId = $this->extractVlanIdFromSvi($iface->name);
            if ($vlanId === null) {
                $warnings[] = "No se pudo extraer VLAN ID de interfaz SVI: {$iface->name}";
                continue;
            }

            $vlanName = $vlanNames[$vlanId] ?? "VLAN{$vlanId}";

            foreach ($iface->ipAddresses as $ipEntry) {
                [$ip, $prefix] = $this->splitCidr((string) $ipEntry);
                if ($ip) {
                    $lines[] = "configure vlan \"{$vlanName}\" ipaddress {$ip}/{$prefix}";
                    $lines[] = "enable ipforwarding vlan \"{$vlanName}\"";
                }
            }

            if ($iface->shutdown) {
                $lines[] = "# NOTA: Interfaz {$iface->name} estaba en shutdown — VLAN IP deshabilitada";
            }
        }

        $features[] = 'svi';
        return [implode("\n", $lines), $features, $warnings];
    }

    /** @return array{string, string[]} */
    private function generateDhcpRelay(NetworkDevice $device, array $vlanNames): array
    {
        $lines    = [];
        $features = [];
        $servers  = [];

        foreach ($device->interfaces as $iface) {
            if (empty($iface->helperAddresses)) {
                continue;
            }

            $vlanId   = $this->extractVlanIdFromSvi($iface->name);
            $vlanName = $vlanId ? ($vlanNames[$vlanId] ?? "VLAN{$vlanId}") : $iface->name;

            foreach ($iface->helperAddresses as $server) {
                $servers[$server] = true;
                $lines[]          = "enable bootprelay vlan \"{$vlanName}\"";
            }
        }

        if (empty($lines)) {
            return ['', []];
        }

        // Agregar servidores globales primero (antes de enable por VLAN)
        $serverLines = [];
        foreach (array_keys($servers) as $srv) {
            $serverLines[] = "configure bootprelay add {$srv}";
        }

        $header   = ['# ── DHCP Relay ───────────────────────────────────────────────'];
        $all      = array_merge($header, $serverLines, $lines);
        $features = ['dhcp-relay'];

        return [implode("\n", $all), $features];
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

        $lines[] = '# ── Link Aggregation (LACP) ──────────────────────────────────';

        foreach ($device->lagGroups as $lag) {
            /** @var LAGGroup $lag */
            if (empty($lag->members)) {
                $warnings[] = "LAG {$lag->id} no tiene miembros definidos — omitido";
                continue;
            }

            // Traducir puertos miembros a numeración EXOS
            $exosPorts = array_map(
                fn ($m) => $portMap[$m] ?? $this->translatePort($m),
                $lag->members
            );

            // El master es el primer puerto (orden EXOS)
            $master    = $exosPorts[0];
            $portList  = implode(',', $exosPorts);

            // Algoritmo de hash
            $algorithm = match ($lag->hashAlgorithm) {
                'address-based-L3', 'address-based-L3-L4' => 'address-based L3_L4',
                'address-based-L4'                        => 'address-based L4',
                default                                   => 'address-based L3_L4',
            };

            // Modo LACP
            $isLacp = in_array($lag->mode, ['lacp-active', 'lacp-passive'], true);
            $lacpStr = $isLacp ? ' lacp' : '';

            $lines[] = "enable sharing {$master} grouping {$portList} algorithm {$algorithm}{$lacpStr}";

            if ($lag->description) {
                $lines[] = "# LAG {$lag->id}: {$lag->description}";
            }

            if ($lag->mlag) {
                $lines[] = "# NOTA: LAG {$lag->id} tiene MLAG configurado — revisar configuración MLAG con peer";
                $warnings[] = "LAG {$lag->id} usa MLAG — configuración adicional requerida";
            }
        }

        if (count($lines) > 1) {
            $features[] = 'lacp';
        }

        return [implode("\n", $lines), $features, $warnings];
    }

    /** @return array{string, string[], string[]} */
    private function generatePortVlanAssignment(
        NetworkDevice $device,
        array $portMap,
        array $vlanNames
    ): array {
        $lines    = [];
        $features = [];
        $warnings = [];

        // Construir mapa VLAN→puertos untagged y tagged
        $untaggedMap = []; // vlanId → [port, ...]
        $taggedMap   = []; // vlanId → [port, ...]
        $edgePorts   = []; // puertos con PortFast

        foreach ($device->interfaces as $iface) {
            // Solo interfaces físicas o LAG masters (no miembros, no SVIs)
            if ($iface->isSVI() || $iface->isLoopback()) {
                continue;
            }

            // Si es miembro de LAG, la VLAN se aplica al master (Port-channel)
            if ($iface->lagGroupId !== null) {
                continue;
            }

            $exosPort = $portMap[$iface->name] ?? $this->translatePort($iface->name);
            if ($exosPort === '') {
                continue;
            }

            if ($iface->stpPortfast) {
                $edgePorts[] = $exosPort;
            }

            switch ($iface->mode) {
                case 'access':
                    $vid = $iface->accessVlan ?? 1;
                    $untaggedMap[$vid][] = $exosPort;
                    break;

                case 'trunk':
                    $nativeVid = $iface->nativeVlan ?? 1;
                    $allowed   = $iface->trunkAllowedVlans;

                    // Native/untagged
                    $untaggedMap[$nativeVid][] = $exosPort;

                    // Tagged
                    foreach ($allowed as $vid) {
                        if ($vid === $nativeVid) {
                            continue;
                        }
                        $taggedMap[$vid][] = $exosPort;
                    }
                    break;

                case 'routed':
                    // Interfaz L3 directa — no aplica VLAN
                    $warnings[] = "Puerto {$iface->name} es L3 routed — no tiene equivalente directo en EXOS sin IP de VLAN";
                    break;
            }

            // Aplicar VLAN también a Port-channel (LAG master interface)
            if ($this->isPortChannel($iface->name)) {
                $lagId = $this->extractLagId($iface->name);
                if ($lagId !== null) {
                    $lag = $this->findLagGroup($device, $lagId);
                    if ($lag && ! empty($lag->members)) {
                        $masterPort = $portMap[$lag->members[0]] ?? $this->translatePort($lag->members[0]);
                        // Reasignar al puerto master real del LAG
                        if ($iface->mode === 'access') {
                            $vid = $iface->accessVlan ?? 1;
                            $untaggedMap[$vid][] = $masterPort;
                        } elseif ($iface->mode === 'trunk') {
                            $nativeVid = $iface->nativeVlan ?? 1;
                            $untaggedMap[$nativeVid][] = $masterPort;
                            foreach ($iface->trunkAllowedVlans as $vid) {
                                if ($vid !== $nativeVid) {
                                    $taggedMap[$vid][] = $masterPort;
                                }
                            }
                        }
                    }
                }
            }
        }

        if (empty($untaggedMap) && empty($taggedMap)) {
            return ['', [], []];
        }

        $lines[] = '# ── Asignación de puertos a VLANs ────────────────────────────';
        $lines[] = '# (EXOS es VLAN-céntrico: se configura por VLAN, no por puerto)';

        // Untagged (access ports)
        foreach ($untaggedMap as $vid => $ports) {
            if ($vid === 1) {
                continue; // Default VLAN — ya asignados por defecto
            }
            $vlanName  = $vlanNames[$vid] ?? "VLAN{$vid}";
            $portList  = implode(',', array_unique($ports));
            $lines[]   = "configure vlan \"{$vlanName}\" add ports {$portList} untagged";
        }

        // Tagged (trunk ports)
        foreach ($taggedMap as $vid => $ports) {
            $vlanName  = $vlanNames[$vid] ?? "VLAN{$vid}";
            $portList  = implode(',', array_unique($ports));
            $lines[]   = "configure vlan \"{$vlanName}\" add ports {$portList} tagged";
        }

        // Edge ports (PortFast)
        if (! empty($edgePorts)) {
            $edgeList = implode(',', array_unique($edgePorts));
            $lines[]  = "# PortFast equivalente en EXOS (edge ports)";
            $lines[]  = "configure stpd s0 ports link-type edge {$edgeList}";
        }

        $features[] = 'port-vlan-assignment';
        return [implode("\n", $lines), $features, $warnings];
    }

    /** @return array{string, string[], string[]} */
    private function generateStp(NetworkDevice $device, array $vlanNames): array
    {
        if ($device->stp === null) {
            return ['', [], []];
        }

        $stp      = $device->stp;
        $lines    = [];
        $features = [];
        $warnings = [];

        $lines[] = '# ── STP ──────────────────────────────────────────────────────';

        $exosMode = self::STP_MODE_MAP[$stp->mode] ?? 'dot1w';

        if ($stp->isMSTP()) {
            // ── MSTP ─────────────────────────────────────────────
            $lines[] = "configure mstp region \"{$stp->mstRegion}\"";
            $lines[] = "configure mstp revision " . ($stp->mstRevision ?? 0);
            $lines[] = '';
            $lines[] = '# CIST (instancia 0)';
            $lines[] = 'configure stpd s0 mode mstp cist';

            if ($stp->globalPriority !== null) {
                $lines[] = "configure stpd s0 priority {$stp->globalPriority}";
            }

            // Instancias MST
            foreach ($stp->instances as $inst) {
                /** @var \App\NetworkModel\Entities\STPInstance $inst */
                $stpdName = "MST{$inst->id}";
                $lines[]  = "create stpd \"{$stpdName}\"";
                $lines[]  = "configure stpd \"{$stpdName}\" mode mstp msti {$inst->id}";

                if (! empty($inst->vlans)) {
                    foreach ($inst->vlans as $vid) {
                        $vlanName = $vlanNames[$vid] ?? "VLAN{$vid}";
                        $lines[]  = "configure stpd \"{$stpdName}\" add vlan \"{$vlanName}\"";
                    }
                }

                if (isset($inst->priority)) {
                    $lines[] = "configure stpd \"{$stpdName}\" priority {$inst->priority}";
                }

                $lines[] = "enable stpd \"{$stpdName}\"";
            }

            $lines[]    = 'enable stpd s0';
            $features[] = 'mstp';

        } else {
            // ── RSTP / PVST+ (→ RSTP en EXOS) ───────────────────
            $lines[] = "configure stpd s0 mode {$exosMode}";

            if ($stp->globalPriority !== null) {
                $lines[] = "configure stpd s0 priority {$stp->globalPriority}";
            }

            // Agregar todas las VLANs activas al dominio STP s0
            foreach ($device->vlans as $vlan) {
                if (! $vlan->active || $vlan->id === 1) {
                    continue;
                }
                $vlanName = $vlanNames[$vlan->id] ?? "VLAN{$vlan->id}";
                $lines[]  = "configure stpd s0 add vlan \"{$vlanName}\"";
            }

            $lines[] = 'enable stpd s0';

            if ($stp->mode === 'pvst' || $stp->mode === 'rapid-pvst') {
                $warnings[] = "PVST+ → EXOS no soporta PVST+. Convertido a RSTP (dot1w) con un único dominio STP.";
            }

            $features[] = 'stp-rstp';
        }

        if ($stp->bpduguardDefault) {
            $lines[]    = '# BPDU Guard global — aplicar por puerto en EXOS:';
            $lines[]    = '# configure stpd s0 ports bpdu-restrict <ports>';
            $warnings[] = 'BPDU Guard global no tiene equivalente directo en EXOS — debe configurarse por puerto';
        }

        return [implode("\n", $lines), $features, $warnings];
    }

    /** @return array{string, string[], string[]} */
    private function generateVrrp(NetworkDevice $device, array $vlanNames): array
    {
        $lines    = [];
        $features = [];
        $warnings = [];

        foreach ($device->interfaces as $iface) {
            if (empty($iface->hsrpGroups)) {
                continue;
            }

            $vlanId = $this->extractVlanIdFromSvi($iface->name);
            if ($vlanId === null) {
                $warnings[] = "Grupos HSRP/VRRP en {$iface->name} — no se pudo mapear a VLAN EXOS";
                continue;
            }

            $vlanName = $vlanNames[$vlanId] ?? "VLAN{$vlanId}";

            foreach ($iface->hsrpGroups as $group) {
                $vrid     = $group->groupId;
                $lines[]  = "create vrrp vlan \"{$vlanName}\" vrid {$vrid}";
                $lines[]  = "configure vrrp vlan \"{$vlanName}\" vrid {$vrid} add {$group->virtualIp}";

                if ($group->priority !== 100) {
                    $lines[] = "configure vrrp vlan \"{$vlanName}\" vrid {$vrid} priority {$group->priority}";
                }

                if ($group->preempt) {
                    $lines[] = "configure vrrp vlan \"{$vlanName}\" vrid {$vrid} preempt";
                }

                if ($group->helloTimer !== null) {
                    $lines[] = "configure vrrp vlan \"{$vlanName}\" vrid {$vrid} advertisement-interval {$group->helloTimer}";
                }

                $lines[] = "enable vrrp vlan \"{$vlanName}\" vrid {$vrid}";
                $lines[] = '';

                if ($group->protocol === 'hsrp') {
                    $warnings[] = "HSRP grupo {$group->groupId} en {$iface->name} → convertido a VRRP. "
                        . "Verificar compatibilidad en el segmento si otros dispositivos siguen con HSRP.";
                }
            }
        }

        if (empty($lines)) {
            return ['', [], []];
        }

        array_unshift($lines, '# ── VRRP (desde HSRP/VRRP del origen) ───────────────────────');
        $features[] = 'vrrp';

        return [implode("\n", $lines), $features, $warnings];
    }

    /** @return array{string, string[], string[]} */
    private function generateOspf(NetworkDevice $device, array $vlanNames): array
    {
        $hasOspf = $device->ospfRouterId !== null || $device->ospfProcessId !== null;

        // También detectar por rutas tipo ospf
        $ospfRoutes = array_filter(
            $device->routes,
            fn ($r) => $r->type === 'ospf'
        );

        if (! $hasOspf && empty($ospfRoutes)) {
            return ['', [], []];
        }

        $lines    = [];
        $warnings = [];

        $lines[] = '# ── OSPF ─────────────────────────────────────────────────────';
        $lines[] = 'enable ospf';

        if ($device->ospfRouterId) {
            $lines[] = "configure ospf routerid {$device->ospfRouterId}";
        }

        // Extraer áreas de las network statements (guardadas como rutas type=ospf)
        $areaMap  = []; // area → [prefixes]
        foreach ($ospfRoutes as $route) {
            $area = str_replace('area:', '', (string) ($route->tag ?? 'area:0.0.0.0'));
            $areaMap[$area][] = $route->prefix . '/' . $this->maskToPrefix((string) $route->mask);
        }

        // Agregar VLANs con IP al OSPF
        // Buscar qué VLAN pertenece a cada área (matching de prefijos)
        $l3Ifaces = array_filter(
            $device->interfaces,
            fn (NetworkInterface $i) => $i->isSVI() && $i->hasLayer3()
        );

        if (! empty($areaMap)) {
            foreach ($l3Ifaces as $iface) {
                $vlanId   = $this->extractVlanIdFromSvi($iface->name);
                $vlanName = $vlanId ? ($vlanNames[$vlanId] ?? "VLAN{$vlanId}") : $iface->name;

                // Intentar mapear a área
                $area = $this->matchIfaceToOspfArea($iface, $areaMap);
                $area = $area ?? array_key_first($areaMap) ?? '0.0.0.0';

                $lines[] = "configure ospf add vlan \"{$vlanName}\" area {$area}";
            }
        } else {
            // Sin network statements — agregar todas las L3 VLANs al area 0
            foreach ($l3Ifaces as $iface) {
                $vlanId   = $this->extractVlanIdFromSvi($iface->name);
                $vlanName = $vlanId ? ($vlanNames[$vlanId] ?? "VLAN{$vlanId}") : $iface->name;
                $lines[]  = "configure ospf add vlan \"{$vlanName}\" area 0.0.0.0";
            }
            $warnings[] = 'Área OSPF no detectada en la configuración origen — todas las VLANs asignadas a area 0.0.0.0';
        }

        if (count($areaMap) > 1) {
            $warnings[] = 'OSPF multi-área detectado — verificar asignación de VLANs a áreas';
        }

        return [implode("\n", $lines), ['ospf'], $warnings];
    }

    /** @return array{string, string[]} */
    private function generateStaticRoutes(NetworkDevice $device): array
    {
        $statics = array_filter(
            $device->routes,
            fn ($r) => $r->type === 'static'
        );

        if (empty($statics)) {
            return ['', []];
        }

        $lines   = [];
        $lines[] = '# ── Rutas estáticas ──────────────────────────────────────────';

        foreach ($statics as $route) {
            $cidr = $route->toCidr();

            if ($route->nextHop) {
                $cmd = "configure iproute add {$cidr} {$route->nextHop}";

                if ($route->metric !== null) {
                    $cmd .= " {$route->metric}";
                }

                $lines[] = $cmd;
            } elseif ($route->exitInterface) {
                $lines[] = "# configure iproute add {$cidr} — revisar next-hop (era {$route->exitInterface})";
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
                    $lines[] = '# ── SNMP ──────────────────────────────────────────────────';
                    $cfg     = $svc->config;

                    foreach ($cfg['communities'] ?? [] as $community) {
                        $name   = $community['name'] ?? 'public';
                        $access = strtolower($community['access'] ?? 'ro');
                        $mode   = ($access === 'rw' || $access === 'readwrite') ? 'readwrite' : 'readonly';
                        $lines[] = "configure snmp add community readonly \"{$name}\"";
                        if ($mode === 'readwrite') {
                            $lines[] = "configure snmp add community readwrite \"{$name}\"";
                        }
                    }

                    if (! empty($cfg['contact'])) {
                        $lines[] = "configure snmp syscontact \"{$cfg['contact']}\"";
                    }

                    if (! empty($cfg['location'])) {
                        $lines[] = "configure snmp syslocation \"{$cfg['location']}\"";
                    }

                    foreach ($cfg['trapReceivers'] ?? [] as $trap) {
                        $ip   = $trap['ip'] ?? '';
                        $comm = $trap['community'] ?? 'public';
                        if ($ip) {
                            $lines[] = "configure snmp add trapreceiver {$ip} community \"{$comm}\"";
                        }
                    }

                    $features[] = 'snmp';
                    break;

                case 'ntp':
                    $lines[] = '# ── NTP (SNTP en EXOS) ───────────────────────────────────';
                    $lines[] = 'enable sntp-client';
                    $cfg     = $svc->config;
                    $servers = $cfg['servers'] ?? [];

                    if (isset($servers[0])) {
                        $lines[] = "configure sntp-client server primary {$servers[0]}";
                    }

                    if (isset($servers[1])) {
                        $lines[] = "configure sntp-client server secondary {$servers[1]}";
                    }

                    $lines[]    = 'configure sntp-client update-interval 300';
                    $features[] = 'ntp';

                    if (count($servers) > 2) {
                        $warnings[] = 'EXOS SNTP soporta máximo 2 servidores NTP (primary/secondary)';
                    }
                    break;

                case 'syslog':
                    $lines[] = '# ── Syslog ───────────────────────────────────────────────';
                    $cfg     = $svc->config;

                    foreach ($cfg['hosts'] ?? [] as $host) {
                        $facility = $cfg['facility'] ?? 'local7';
                        $level    = $cfg['level']    ?? 'informational';
                        $lines[]  = "configure syslog add {$host} {$facility} {$level}";
                        $lines[]  = "enable log target syslog {$host} {$facility} {$level}";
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

        // ─── SSH ─────────────────────────────────────────────────
        $sshSvc = $this->findService($device, 'ssh');
        if ($sshSvc) {
            $lines[]    = '# ── SSH ──────────────────────────────────────────────────────';
            $lines[]    = 'enable ssh2';
            $features[] = 'ssh';
        }

        // ─── Usuarios locales ─────────────────────────────────────
        $mgmt = $device->management;
        if ($mgmt && ! empty($mgmt->localUsers)) {
            $lines[] = '# ── Usuarios locales ─────────────────────────────────────────';
            foreach ($mgmt->localUsers as $user) {
                $username = $user['username'] ?? $user['name'] ?? '';
                $privilege = (int) ($user['privilege'] ?? 1);
                $role      = $privilege >= 15 ? 'admin' : 'user';

                if ($username !== '') {
                    $lines[]    = "create account {$role} \"{$username}\"";
                    $features[] = 'local-users';
                }
            }
        }

        // ─── TACACS+ ─────────────────────────────────────────────
        $tacacsSvc = $this->findService($device, 'tacacs');
        if ($tacacsSvc) {
            $cfg     = $tacacsSvc->config;
            $servers = $cfg['servers'] ?? [];

            if (! empty($servers)) {
                $lines[] = '# ── TACACS+ ──────────────────────────────────────────────────';

                foreach ($servers as $idx => $srv) {
                    $ip   = $srv['ip']   ?? '';
                    $port = $srv['port'] ?? 49;
                    $key  = $srv['key']  ?? '';

                    if ($ip === '') {
                        continue;
                    }

                    $priority = $idx === 0 ? 'primary' : 'secondary';
                    $lines[]  = "configure tacacs {$priority} server {$ip} {$port} shared-secret \"{$key}\"";
                }

                $lines[]    = 'enable tacacs';
                $lines[]    = 'configure tacacs authorization exec default-user-level administrator';
                $features[] = 'tacacs';
            }
        }

        // ─── RADIUS ──────────────────────────────────────────────
        $radiusSvc = $this->findService($device, 'radius');
        if ($radiusSvc) {
            $cfg     = $radiusSvc->config;
            $servers = $cfg['servers'] ?? [];

            if (! empty($servers)) {
                $lines[] = '# ── RADIUS ───────────────────────────────────────────────────';

                foreach ($servers as $idx => $srv) {
                    $ip   = $srv['ip']   ?? '';
                    $port = $srv['port'] ?? 1812;
                    $key  = $srv['key']  ?? '';

                    if ($ip === '') {
                        continue;
                    }

                    $priority = $idx === 0 ? 'primary' : 'secondary';
                    $lines[]  = "configure radius {$priority} server {$ip} {$port} client-ip mgmt shared-secret \"{$key}\"";
                }

                $lines[]    = 'enable radius';
                $features[] = 'radius';
            }
        }

        return [empty($lines) ? '' : implode("\n", $lines), $features];
    }

    /**
     * Genera comentarios de restricciones y pendientes al final de la config.
     *
     * @return array{string, array, array} [section, blockedFeatures, pendingFeatures]
     */
    private function generateRestrictions(NetworkDevice $device, array $context): array
    {
        $lines   = [];
        $blocked = [];
        $pending = [];

        // ─── ACL ─────────────────────────────────────────────────
        if (! empty($device->acls)) {
            $lines[] = '# ═══════════════════════════════════════════════════════════';
            $lines[] = '# RESTRICCIÓN CRÍTICA: ACL';
            $lines[] = '# Las ACLs en Extreme EXOS requieren licencia "Policy" (opcional).';
            $lines[] = '# La sintaxis es completamente diferente (Policy-based).';
            $lines[] = '# Las siguientes ACLs del origen NO han sido convertidas:';

            foreach ($device->acls as $acl) {
                $lines[] = "#   - ACL: {$acl->name} ({$acl->type}, " . count($acl->entries) . " entradas)";
            }

            $lines[] = '# Referencia: configure policy rule / enable policy';
            $lines[] = '';

            $blocked['acl'] = 'Requiere licencia Policy en EXOS. Sintaxis completamente diferente.';
        }

        // ─── VRF ─────────────────────────────────────────────────
        if (! empty($device->vrfs)) {
            $vrfNonMgmt = array_filter(
                $device->vrfs,
                fn ($v) => ! $v->isMgmtVrf()
            );

            if (! empty($vrfNonMgmt)) {
                $lines[] = '# ═══════════════════════════════════════════════════════════';
                $lines[] = '# RESTRICCIÓN CRÍTICA: VRF';
                $lines[] = '# EXOS no soporta VRFs en switches de acceso/distribución estándar.';
                $lines[] = '# Solo existe VR-Default y VR-Mgmt como virtual routers fijos.';
                $lines[] = '# Los siguientes VRFs del origen no pueden ser convertidos:';

                foreach ($vrfNonMgmt as $vrf) {
                    $lines[] = "#   - VRF: {$vrf->name}" . ($vrf->rd ? " (RD: {$vrf->rd})" : '');
                }

                $lines[] = '';
                $blocked['vrf'] = 'EXOS no soporta VRFs — solo VR-Default y VR-Mgmt.';
            }
        }

        // ─── BGP ─────────────────────────────────────────────────
        if ($device->bgpAsn !== null) {
            $lines[] = '# ═══════════════════════════════════════════════════════════';
            $lines[] = '# RESTRICCIÓN CRÍTICA: BGP';
            $lines[] = "# BGP AS {$device->bgpAsn} detectado en el origen.";
            $lines[] = '# BGP en EXOS requiere licencia "Advanced Edge" o "Core".';
            $lines[] = '# Verificar licenciamiento antes de implementar.';
            $lines[] = '# Referencia: enable bgp / configure bgp AS-number {asn}';
            $lines[] = '';

            $blocked['bgp'] = "BGP AS {$device->bgpAsn} — requiere licencia Advanced Edge en EXOS.";
        }

        // ─── QoS ─────────────────────────────────────────────────
        if (! empty($device->qosPolicies)) {
            $lines[] = '# ═══════════════════════════════════════════════════════════';
            $lines[] = '# PENDIENTE: QoS';
            $lines[] = '# El modelo QoS de EXOS (DiffServ) es diferente al de Cisco (MQC).';
            $lines[] = '# Las siguientes políticas QoS requieren adaptación manual:';

            foreach ($device->qosPolicies as $policy) {
                $lines[] = "#   - Policy: {$policy->name} ({$policy->direction})";
            }

            $lines[] = '# Referencia: configure qos dscp-mapping / configure diffserv examination';
            $lines[] = '';

            $pending['qos'] = 'Modelo QoS diferente (EXOS DiffServ vs Cisco MQC). Requiere adaptación manual.';
        }

        if (empty($lines)) {
            return ['', [], []];
        }

        $header  = ['# ── Restricciones y pendientes ───────────────────────────────'];
        $all     = array_merge($header, $lines);

        return [implode("\n", $all), $blocked, $pending];
    }

    // ─── Helpers ──────────────────────────────────────────────────

    /**
     * Traduce nombre de puerto IOS/IOS-XE a número de puerto EXOS.
     *
     * GigabitEthernet1/0/1  → 1:1   (stack: slot:port)
     * GigabitEthernet0/1    → 1     (standalone)
     * FastEthernet0/1       → 1
     * TenGigabitEthernet1/1 → 1
     */
    public function translatePort(string $iosPort): string
    {
        // Abreviaciones comunes
        $port = preg_replace('/\s+/', '', $iosPort);

        // 3 niveles: Gi1/0/24 o GigabitEthernet1/0/24 → 1:24
        if (preg_match(
            '/^(?:Gi|GigabitEthernet|Te|TenGigabitEthernet|Fa|FastEthernet)(\d+)\/(\d+)\/(\d+)$/i',
            $port, $m
        )) {
            return "{$m[1]}:{$m[3]}";
        }

        // 2 niveles: Gi0/24 → 24, Gi1/24 → 1:24
        if (preg_match(
            '/^(?:Gi|GigabitEthernet|Te|TenGigabitEthernet|Fa|FastEthernet)(\d+)\/(\d+)$/i',
            $port, $m
        )) {
            return $m[1] === '0' ? $m[2] : "{$m[1]}:{$m[2]}";
        }

        // Solo número al final: Ethernet1 → 1
        if (preg_match('/(\d+)$/', $port, $m)) {
            return $m[1];
        }

        return $port;
    }

    /**
     * Construye mapa portName → exosPort para todos los puertos del dispositivo.
     */
    private function buildPortMap(NetworkDevice $device): array
    {
        $map = [];
        foreach ($device->interfaces as $iface) {
            if ($iface->isPhysical() || $iface->isLAGMaster()) {
                $exos = $this->translatePort($iface->name);
                if ($exos !== '') {
                    $map[$iface->name] = $exos;
                }
            }
        }

        // También mapear miembros de LAG
        foreach ($device->lagGroups as $lag) {
            foreach ($lag->members as $member) {
                if (! isset($map[$member])) {
                    $map[$member] = $this->translatePort($member);
                }
            }
        }

        return $map;
    }

    /**
     * Construye mapa vlanId → nombre EXOS (sanitizado).
     */
    private function buildVlanNameMap(NetworkDevice $device): array
    {
        $map = [];
        foreach ($device->vlans as $vlan) {
            $name       = $vlan->name !== '' ? $this->sanitizeVlanName($vlan->name) : "VLAN{$vlan->id}";
            $map[$vlan->id] = $name;
        }
        return $map;
    }

    /**
     * Sanitiza el nombre de VLAN para EXOS (máx 32 chars, sin espacios).
     */
    private function sanitizeVlanName(string $name): string
    {
        // EXOS permite máx 32 caracteres, sin espacios
        $name = str_replace(' ', '-', trim($name));
        return substr($name, 0, 32);
    }

    /**
     * Extrae el ID de VLAN desde el nombre de una SVI.
     * Vlan100, vlan 100, interface vlan 100 → 100
     */
    private function extractVlanIdFromSvi(string $name): ?int
    {
        if (preg_match('/vlan\s*(\d+)/i', $name, $m)) {
            return (int) $m[1];
        }
        return null;
    }

    /**
     * Divide una entrada IP (CIDR o IP/mask) en [ip, prefixLen].
     */
    private function splitCidr(string $entry): array
    {
        $entry = trim($entry);

        if (str_contains($entry, '/')) {
            [$ip, $prefix] = explode('/', $entry, 2);
            // Si prefix es máscara (255.x.x.x) convertir a CIDR
            if (str_contains($prefix, '.')) {
                $prefix = $this->maskToPrefix($prefix);
            }
            return [trim($ip), trim($prefix)];
        }

        // Solo IP sin máscara
        if (filter_var($entry, FILTER_VALIDATE_IP)) {
            return [$entry, '32'];
        }

        return [null, null];
    }

    /**
     * Convierte máscara de subred a longitud de prefijo CIDR.
     * 255.255.255.0 → 24
     */
    private function maskToPrefix(string $mask): string
    {
        if (is_numeric($mask)) {
            return $mask; // Ya es prefijo
        }
        if (! filter_var($mask, FILTER_VALIDATE_IP)) {
            return '24'; // fallback
        }
        return (string) strlen(rtrim(decbin(ip2long($mask)), '0'));
    }

    /**
     * Busca si una interfaz SVI cae dentro de alguna de las áreas OSPF.
     *
     * @param array $areaMap ['0.0.0.0' => ['10.0.0.0/24', ...]]
     */
    private function matchIfaceToOspfArea(NetworkInterface $iface, array $areaMap): ?string
    {
        foreach ($iface->ipAddresses as $ipEntry) {
            [$ip] = $this->splitCidr((string) $ipEntry);
            if (! $ip) {
                continue;
            }
            $ipLong = ip2long($ip);

            foreach ($areaMap as $area => $prefixes) {
                foreach ($prefixes as $prefix) {
                    [$net, $len] = explode('/', $prefix, 2);
                    $netLong  = ip2long($net);
                    $mask     = ~((1 << (32 - (int) $len)) - 1) & 0xFFFFFFFF;

                    if (($ipLong & $mask) === ($netLong & $mask)) {
                        return $area;
                    }
                }
            }
        }
        return null;
    }

    /**
     * Busca la interfaz de gestión (loopback o la primera L3 que no sea SVI de usuario).
     */
    private function findManagementInterface(NetworkDevice $device): ?NetworkInterface
    {
        foreach ($device->interfaces as $iface) {
            if ($iface->isLoopback() && $iface->hasLayer3()) {
                return $iface;
            }
        }
        return null;
    }

    /**
     * Busca un ServiceConfig por tipo en el dispositivo.
     */
    private function findService(NetworkDevice $device, string $type): ?ServiceConfig
    {
        foreach ($device->services as $svc) {
            if ($svc->type === $type) {
                return $svc;
            }
        }
        return null;
    }

    private function isPortChannel(string $name): bool
    {
        return (bool) preg_match('/Port-channel\d+/i', $name);
    }

    private function extractLagId(string $name): ?int
    {
        if (preg_match('/Port-channel(\d+)/i', $name, $m)) {
            return (int) $m[1];
        }
        return null;
    }

    private function findLagGroup(NetworkDevice $device, int $id): ?LAGGroup
    {
        foreach ($device->lagGroups as $lag) {
            if ($lag->id === $id) {
                return $lag;
            }
        }
        return null;
    }
}
