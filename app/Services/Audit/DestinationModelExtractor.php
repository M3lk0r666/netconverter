<?php

declare(strict_types=1);

namespace App\Services\Audit;

/**
 * Extrae un modelo funcional ligero de la configuración destino generada.
 *
 * Principio: NO parsea sintaxis — extrae FUNCIONALIDAD.
 * Soporta EXOS y Aruba OS-CX con detección automática.
 *
 * El modelo resultante (DestinationFunctionalModel) se compara contra
 * el NetworkDevice del origen para detectar diferencias funcionales.
 */
class DestinationModelExtractor
{
    /**
     * Extrae el modelo funcional de la configuración destino.
     *
     * @param string $config Texto de la configuración generada.
     * @param string $vendor Slug del vendor destino ('extreme-exos', 'aruba-os-cx').
     */
    public function extract(string $config, string $vendor): DestinationFunctionalModel
    {
        return match ($vendor) {
            'extreme-exos' => $this->extractExos($config),
            'aruba-os-cx'  => $this->extractAruba($config),
            default        => $this->extractGeneric($config),
        };
    }

    // ─── EXOS ─────────────────────────────────────────────────────

    private function extractExos(string $config): DestinationFunctionalModel
    {
        $model = new DestinationFunctionalModel();

        // ── VLANs ────────────────────────────────────────────────
        // Acepta: create vlan "USUARIOS" tag 100
        //         create vlan USUARIOS tag 100   (LLM sin comillas)
        if (preg_match_all('/create\s+vlan\s+"?([^"\s]+)"?\s+tag\s+(\d+)/i', $config, $m, PREG_SET_ORDER)) {
            foreach ($m as $match) {
                $model->vlans[(int) $match[2]] = $match[1];
            }
        }

        // ── SVIs con IP ───────────────────────────────────────────
        // Acepta: configure vlan "GESTION" ipaddress 10.0.3.10/24
        //         configure vlan GESTION ipaddress 10.0.3.10 255.255.255.0
        //         configure vlan GESTION ipaddress 10.0.3.10/24
        if (preg_match_all(
            '/configure\s+vlan\s+"?([^"\s]+)"?\s+ipaddress\s+([\d.]+(?:\/\d+)?)/i',
            $config, $m, PREG_SET_ORDER
        )) {
            foreach ($m as $match) {
                $model->svisWithIp[$match[1]] = $match[2];
            }
        }

        // ── Puertos untagged (access) por VLAN ───────────────────
        // Acepta: configure vlan "USUARIOS" add ports 1,2 untagged
        //         configure vlan USUARIOS add ports 1,2 untagged
        if (preg_match_all(
            '/configure\s+vlan\s+"?([^"\s]+)"?\s+add\s+ports\s+([\d:,\s]+)\s+untagged/i',
            $config, $m, PREG_SET_ORDER
        )) {
            foreach ($m as $match) {
                $ports = $this->parsePorts($match[2]);
                $model->accessPortsByVlan[$match[1]] = array_merge(
                    $model->accessPortsByVlan[$match[1]] ?? [],
                    $ports
                );
                $model->totalAccessPorts += count($ports);
            }
        }

        // Fallback: detecta asignaciones de acceso con sintaxis alternativa que
        // algunos LLMs generan erróneamente: "configure ports X mode access vlan NAME"
        // Se cuenta como acceso aunque la sintaxis no sea EXOS estricto.
        if ($model->totalAccessPorts === 0) {
            $model->totalAccessPorts = preg_match_all(
                '/configure\s+ports?\s+[\d:,]+\s+mode\s+access/i', $config
            );
        }

        // ── Puertos tagged (trunk) por VLAN ──────────────────────
        // Acepta: configure vlan "USUARIOS" add ports 23,24 tagged
        //         configure vlan USUARIOS add ports 23,24 tagged
        if (preg_match_all(
            '/configure\s+vlan\s+"?([^"\s]+)"?\s+add\s+ports\s+([\d:,\s]+)\s+tagged/i',
            $config, $m, PREG_SET_ORDER
        )) {
            foreach ($m as $match) {
                $ports = $this->parsePorts($match[2]);
                $model->taggedPortsByVlan[$match[1]] = array_merge(
                    $model->taggedPortsByVlan[$match[1]] ?? [],
                    $ports
                );
                $model->totalTrunkPorts += count($ports);
            }
        }

        // Fallback tagged: "configure ports X add vlan NAME tagged"
        if ($model->totalTrunkPorts === 0) {
            $model->totalTrunkPorts = preg_match_all(
                '/configure\s+ports?\s+[\d:,\-]+\s+add\s+vlan\s+\S+\s+tagged/i', $config
            );
        }

        // ── LAG / Link Aggregation ────────────────────────────────
        // Sintaxis correcta:  enable sharing MASTER grouping PORT_LIST algorithm ... lacp
        // Fallback LLM:       enable sharing MASTER group N lacp
        //                     enable sharing MASTER lacp
        if (preg_match_all('/enable\s+sharing\s+(\S+)\s+grouping\s+([\d:,\s]+)\s+algorithm/i', $config, $m, PREG_SET_ORDER)) {
            foreach ($m as $match) {
                $members = $this->parsePorts($match[2]);
                $model->lagGroups[] = [
                    'master'  => trim($match[1]),
                    'members' => $members,
                    'lacp'    => (bool) preg_match('/\blacp\b/i', $config),
                ];
            }
        }

        // Fallback: enable sharing PORT group N lacp  (sintaxis parcialmente incorrecta)
        if (empty($model->lagGroups)) {
            if (preg_match_all('/enable\s+sharing\s+(\S+)(?:\s+group(?:ing)?\s+[\d:,\s]+).*\blacp\b/i', $config, $m, PREG_SET_ORDER)) {
                foreach ($m as $match) {
                    $model->lagGroups[] = [
                        'master'  => trim($match[1]),
                        'members' => [],
                        'lacp'    => true,
                    ];
                }
            }
        }

        // ── STP ───────────────────────────────────────────────────
        if (preg_match('/configure\s+stpd\s+\S+\s+mode\s+(\S+)/i', $config, $m)) {
            $model->stpMode = strtolower($m[1]);
        }
        $model->stpEnabled = (bool) preg_match('/enable\s+(?:stpd|mstp|stp)\b/i', $config);

        // configure mstp region → MSTP activo
        // Acepta: configure mstp region "NOMBRE"
        //         configure mstp region NOMBRE
        if (preg_match('/configure\s+mstp\s+region/i', $config)) {
            $model->stpMode   = 'mstp';
            $model->stpEnabled = true;
            $model->mstpRegion = $this->extractValue(
                '/configure\s+mstp\s+region\s+"?([^"\s\n]+)"?/i', $config
            );
        }

        // ── OSPF ──────────────────────────────────────────────────
        $model->ospfEnabled    = (bool) preg_match('/enable\s+ospf\b/i', $config);
        $model->ospfRouterId   = $this->extractValue('/configure\s+ospf\s+routerid\s+([\d.]+)/i', $config);

        // Contar VLANs en OSPF
        $model->ospfVlanCount  = preg_match_all('/configure\s+ospf\s+add\s+vlan/i', $config);

        // ── BGP ───────────────────────────────────────────────────
        $model->bgpPresent     = (bool) preg_match('/enable\s+bgp\b/i', $config);
        if (preg_match('/configure\s+bgp\s+AS-number\s+(\d+)/i', $config, $m)) {
            $model->bgpAsn = (int) $m[1];
        }

        // ── Rutas estáticas ───────────────────────────────────────
        // configure iproute add PREFIX NEXTHOP
        $model->staticRouteCount = preg_match_all('/configure\s+iproute\s+add\b/i', $config);

        // ── DHCP Relay ────────────────────────────────────────────
        if (preg_match_all('/enable\s+bootprelay\s+vlan\s+"([^"]+)"/i', $config, $m, PREG_SET_ORDER)) {
            foreach ($m as $match) {
                $model->dhcpRelayVlans[] = $match[1];
            }
        }
        $model->dhcpRelayEnabled = ! empty($model->dhcpRelayVlans)
            || (bool) preg_match('/configure\s+bootprelay\s+add/i', $config);

        // ── VRRP ──────────────────────────────────────────────────
        $model->vrrpPresent  = (bool) preg_match('/create\s+vrrp\s+vlan/i', $config);
        $model->vrrpGroupCount = preg_match_all('/create\s+vrrp\s+vlan/i', $config);

        // ── SNMP ──────────────────────────────────────────────────
        $model->snmpPresent     = (bool) preg_match('/configure\s+snmp\s+add\s+community/i', $config);
        $model->snmpCommunities = preg_match_all('/configure\s+snmp\s+add\s+community/i', $config);

        // ── NTP ───────────────────────────────────────────────────
        $model->ntpPresent      = (bool) preg_match('/enable\s+sntp-client/i', $config);
        $model->ntpServerCount  = preg_match_all('/configure\s+sntp-client\s+server/i', $config);

        // ── Syslog ────────────────────────────────────────────────
        $model->syslogPresent   = (bool) preg_match('/configure\s+syslog\s+add/i', $config);

        // ── SSH ───────────────────────────────────────────────────
        $model->sshPresent      = (bool) preg_match('/enable\s+ssh2/i', $config);

        // ── AAA (TACACS/RADIUS) ───────────────────────────────────
        $model->tacacsPresent   = (bool) preg_match('/configure\s+tacacs\s+(primary|secondary)\s+server/i', $config);
        $model->radiusPresent   = (bool) preg_match('/configure\s+radius\s+(primary|secondary)\s+server/i', $config);

        // ── ACLs ─────────────────────────────────────────────────
        // En EXOS las ACLs son una RESTRICCIÓN — buscar comentarios de restricción
        $model->aclRestricted   = (bool) preg_match('/RESTRICCI[ÓO]N.*ACL|ACL.*licencia\s+Policy/i', $config);
        $model->aclPolicies     = preg_match_all('/configure\s+policy\s+rule/i', $config);

        // ── VRFs ──────────────────────────────────────────────────
        $model->vrfRestricted   = (bool) preg_match('/RESTRICCI[ÓO]N.*VRF|VRF.*no\s+soportado/i', $config);

        // ── Usuarios locales ──────────────────────────────────────
        $model->localUserCount  = preg_match_all('/create\s+account\s+\S+\s+"\S+"/i', $config);

        // ── Gestión IP ────────────────────────────────────────────
        $model->managementIp = $this->extractValue(
            '/configure\s+vlan\s+Mgmt\s+ipaddress\s+([\d.\/]+)/i', $config
        );

        return $model;
    }

    // ─── Aruba OS-CX ──────────────────────────────────────────────

    private function extractAruba(string $config): DestinationFunctionalModel
    {
        $model = new DestinationFunctionalModel();

        // VLANs: vlan ID\n    name NAME
        if (preg_match_all('/^vlan\s+(\d+)/im', $config, $vlanIds)) {
            foreach ($vlanIds[1] as $vid) {
                // Buscar nombre a continuación
                if (preg_match('/^vlan\s+' . $vid . '\s*\n\s+name\s+(\S+)/im', $config, $nm)) {
                    $model->vlans[(int) $vid] = $nm[1];
                } else {
                    $model->vlans[(int) $vid] = "VLAN{$vid}";
                }
            }
        }

        // SVIs: interface vlan ID\n    ip address IP/PREFIX
        if (preg_match_all('/^interface\s+vlan\s+(\d+)/im', $config, $m, PREG_SET_ORDER)) {
            foreach ($m as $match) {
                $vid = $match[1];
                if (preg_match('/^interface\s+vlan\s+' . $vid . '\s*\n(?:.*\n)*?\s+ip\s+address\s+([\d.\/]+)/im', $config, $ip)) {
                    $model->svisWithIp["VLAN{$vid}"] = $ip[1];
                }
            }
        }

        // Access ports
        $model->totalAccessPorts = preg_match_all('/vlan\s+access\s+\d+/i', $config);

        // Trunk ports
        $model->totalTrunkPorts  = preg_match_all('/vlan\s+trunk\s+allowed/i', $config);

        // LAG: interface lag ID\n    lacp mode
        if (preg_match_all('/^interface\s+lag\s+(\d+)/im', $config, $m, PREG_SET_ORDER)) {
            foreach ($m as $match) {
                $model->lagGroups[] = ['id' => $match[1]];
            }
        }

        // STP
        $model->stpEnabled = (bool) preg_match('/spanning-tree/i', $config);
        if (preg_match('/spanning-tree\s+mode\s+(\S+)/i', $config, $m)) {
            $model->stpMode = strtolower($m[1]);
        }

        // OSPF
        $model->ospfEnabled   = (bool) preg_match('/router\s+ospf\s+\d+/i', $config);
        $model->ospfRouterId  = $this->extractValue('/router-id\s+([\d.]+)/i', $config);
        $model->ospfVlanCount = preg_match_all('/ip\s+ospf\s+\d+\s+area/i', $config);

        // BGP
        $model->bgpPresent = (bool) preg_match('/router\s+bgp\s+\d+/i', $config);

        // Static routes
        $model->staticRouteCount = preg_match_all('/^ip\s+route\s+/im', $config);

        // DHCP relay
        $model->dhcpRelayEnabled = (bool) preg_match('/ip\s+helper-address/i', $config);

        // VRRP
        $model->vrrpPresent    = (bool) preg_match('/^\s+vrrp\s+\d+/im', $config);
        $model->vrrpGroupCount = preg_match_all('/^\s+vrrp\s+\d+/im', $config);

        // Services
        $model->snmpPresent      = (bool) preg_match('/snmp-server\s+community/i', $config);
        $model->ntpPresent       = (bool) preg_match('/^ntp\s+server/im', $config);
        $model->ntpServerCount   = preg_match_all('/^ntp\s+server/im', $config);
        $model->syslogPresent    = (bool) preg_match('/^logging\s+\S+/im', $config);
        $model->sshPresent       = (bool) preg_match('/ssh\s+server/i', $config);
        $model->tacacsPresent    = (bool) preg_match('/tacacs-server/i', $config);
        $model->radiusPresent    = (bool) preg_match('/radius-server/i', $config);

        // ACLs (Aruba tiene soporte parcial)
        $model->aclRestricted = (bool) preg_match('/RESTRICCI[ÓO]N.*ACL/i', $config);

        // VRF
        $model->vrfRestricted = false; // Aruba soporta VRF parcialmente

        $model->localUserCount = preg_match_all('/^user\s+\S+\s+group/im', $config);

        return $model;
    }

    private function extractGeneric(string $config): DestinationFunctionalModel
    {
        return new DestinationFunctionalModel();
    }

    // ─── Helpers ──────────────────────────────────────────────────

    private function extractValue(string $pattern, string $config): ?string
    {
        if (preg_match($pattern, $config, $m)) {
            return $m[1] ?? null;
        }
        return null;
    }

    /**
     * Parsea una lista de puertos EXOS: "1,2,3" o "1:1,1:2" o "1, 2, 3"
     * @return string[]
     */
    private function parsePorts(string $portStr): array
    {
        $ports = preg_split('/[\s,]+/', trim($portStr));
        return array_filter(array_map('trim', $ports), fn ($p) => $p !== '');
    }
}
