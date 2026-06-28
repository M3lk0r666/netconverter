<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Feature;
use App\Models\FeatureEquivalence;
use App\Models\Vendor;
use Illuminate\Database\Seeder;

/**
 * Siembra las equivalencias entre vendors para el par más común: Cisco IOS → Extreme EXOS.
 * Las demás combinaciones (NX-OS→EXOS, Huawei→EXOS, etc.) se agregarán en Sprints posteriores.
 *
 * Tipos:
 *   direct      → Misma semántica, diferente sintaxis (VLAN, NTP, Syslog, SNMP)
 *   adapted     → Existe pero con diferencias importantes (HSRP→VRRP, LACP con sharing)
 *   manual      → Requiere intervención del ingeniero (ACL policy files, VRF)
 *   unsupported → El target no lo soporta (MLAG en IOS→EXOS no aplica, EXOS sí tiene MLAG)
 */
class FeatureEquivalenceSeeder extends Seeder
{
    public function run(): void
    {
        $vendorMap  = Vendor::pluck('id', 'slug')->toArray();
        $featureMap = Feature::pluck('id', 'slug')->toArray();

        $ciscoIos  = $vendorMap['cisco-ios']     ?? null;
        $ciscoNxos = $vendorMap['cisco-nxos']    ?? null;
        $exos      = $vendorMap['extreme-exos']  ?? null;
        $huawei    = $vendorMap['huawei-vrp']    ?? null;

        if (! $exos) {
            $this->command->error('Vendor extreme-exos no encontrado.');
            return;
        }

        // ── Cisco IOS → Extreme EXOS ────────────────────────────────────────
        if ($ciscoIos) {
            $entries = [
                [
                    'feature'      => 'vlan',
                    'mapping_type' => 'direct',
                    'conversion_notes' => 'IOS: vlan <id> / name <n>. EXOS: create vlan <NAME> tag <VID>. El nombre va antes del tag en EXOS.',
                ],
                [
                    'feature'      => 'port-access',
                    'mapping_type' => 'adapted',
                    'conversion_notes' => 'IOS: switchport mode access + switchport access vlan <id>. EXOS: configure vlan <NAME> add ports <PORT> untagged. No hay comando de modo de puerto en EXOS; el modo se define por la VLAN.',
                ],
                [
                    'feature'      => 'port-trunk',
                    'mapping_type' => 'adapted',
                    'conversion_notes' => 'IOS: switchport mode trunk + switchport trunk allowed vlan. EXOS: configure vlan <NAME> add ports <PORT> tagged (repetido por cada VLAN). No hay una lista de VLANs permitidas explícita, se controla por pertenencia a VLANs.',
                ],
                [
                    'feature'      => 'lacp',
                    'mapping_type' => 'adapted',
                    'conversion_notes' => 'IOS: interface Port-channel + channel-group <id> mode active. EXOS: enable sharing <MASTER_PORT> grouping <PORT_LIST> algorithm address-based L2 lacp. El número de Port-channel NO se conserva; el puerto master del LAG identifica el grupo.',
                    'limitations'  => 'EXOS no numera los LAG; se identifica por el puerto master.',
                ],
                [
                    'feature'      => 'mlag',
                    'mapping_type' => 'adapted',
                    'conversion_notes' => 'IOS no tiene MLAG nativo. Si la config original tiene VSS, requiere rediseño. EXOS tiene MLAG nativo con peer-link e ISC.',
                    'limitations'  => 'Si el origen usa VSS de Cisco, la conversión requiere revisión manual del diseño.',
                ],
                [
                    'feature'      => 'stp-rstp',
                    'mapping_type' => 'adapted',
                    'conversion_notes' => 'IOS: spanning-tree mode rapid-pvst. EXOS: configure stpd s0 mode dot1w. IOS usa PVST+ (una instancia por VLAN); EXOS usa un único dominio. Prioridades deben recalcularse.',
                    'limitations'  => 'IOS PVST+ (una STP por VLAN) no tiene equivalente directo en EXOS s0. Revisar topología.',
                ],
                [
                    'feature'      => 'stp-mstp',
                    'mapping_type' => 'direct',
                    'conversion_notes' => 'MSTP es estándar IEEE 802.1s. La región, revisión e instancias se conservan. Ajustar sintaxis EXOS.',
                ],
                [
                    'feature'      => 'port-security',
                    'mapping_type' => 'adapted',
                    'conversion_notes' => 'IOS: switchport port-security maximum <n> / violation shutdown. EXOS: configure port <PORT> mac-limit <n> action blackhole. No hay sticky-MAC ni shutdown automático en EXOS.',
                    'limitations'  => 'EXOS no soporta sticky-MAC ni port-security violation shutdown con recovery.',
                ],
                [
                    'feature'      => 'storm-control',
                    'mapping_type' => 'adapted',
                    'conversion_notes' => 'IOS: storm-control broadcast level <pct>. EXOS: configure port <PORT> rate-limit flood broadcast packets-per-second <pps>. Convertir porcentaje a PPS según velocidad del enlace.',
                    'limitations'  => 'EXOS usa PPS en lugar de porcentaje de ancho de banda.',
                ],
                [
                    'feature'      => 'lldp',
                    'mapping_type' => 'direct',
                    'conversion_notes' => 'IOS: lldp run. EXOS: enable lldp ports all. CDP de Cisco no tiene equivalente en EXOS; usar LLDP.',
                ],
                [
                    'feature'      => 'stacking',
                    'mapping_type' => 'adapted',
                    'conversion_notes' => 'IOS StackWise usa números de miembro (1/0/1). EXOS SummitStack usa slot:port (1:1). Mapear slot IDs.',
                ],
                [
                    'feature'      => 'routing-static',
                    'mapping_type' => 'direct',
                    'conversion_notes' => 'IOS: ip route <net> <mask> <nh>. EXOS: configure iproute add <net> <mask> <nh>.',
                ],
                [
                    'feature'      => 'ospf',
                    'mapping_type' => 'adapted',
                    'conversion_notes' => 'IOS: router ospf <pid> + network <ip> <wc> area <area>. EXOS: create ospf area <area> + configure ospf add vlan <vlan> area <area>. No hay wildcards en EXOS; se configura por VLAN.',
                ],
                [
                    'feature'      => 'bgp',
                    'mapping_type' => 'adapted',
                    'conversion_notes' => 'IOS: router bgp <asn> + neighbor. EXOS: create bgp neighbor <ip> remote-AS <asn>. Verificar licencia EXOS para BGP.',
                ],
                [
                    'feature'      => 'vrrp',
                    'mapping_type' => 'adapted',
                    'conversion_notes' => 'IOS HSRP no es estándar (propietario Cisco). EXOS usa VRRP (estándar). Ajustar timers: HSRP hello 3s/hold 10s → VRRP advertisement 1s por defecto. VIP se conserva.',
                    'limitations'  => 'HSRP grupo ≠ VRRP VRID necesariamente. Verificar que el VRID no esté en conflicto.',
                ],
                [
                    'feature'      => 'dhcp-relay',
                    'mapping_type' => 'direct',
                    'conversion_notes' => 'IOS: ip helper-address <ip>. EXOS: configure bootprelay add <ip> + enable bootprelay ipv4 vlan <vlan>.',
                ],
                [
                    'feature'      => 'vrf',
                    'mapping_type' => 'manual',
                    'conversion_notes' => 'IOS VRF-Lite es complejo. EXOS usa Virtual Routers (VR) con capacidad limitada. Revisar cantidad de VRFs y rutas.',
                    'limitations'  => 'EXOS soporta número limitado de VRs en algunos modelos. Verificar capacidades del hardware.',
                ],
                [
                    'feature'      => 'svi',
                    'mapping_type' => 'adapted',
                    'conversion_notes' => 'IOS: interface Vlan<id> + ip address. EXOS: configure vlan <NAME> ipaddress <IP> <MASK> + enable ipforwarding vlan <NAME>.',
                ],
                [
                    'feature'      => 'acl',
                    'mapping_type' => 'manual',
                    'conversion_notes' => 'IOS ACL (standard/extended/named) no tienen equivalente directo. EXOS usa archivos .pol (policy files) con sintaxis completamente diferente. Requiere reescritura manual.',
                    'limitations'  => 'La conversión de ACLs IOS → EXOS policy files requiere intervención manual. El sistema puede generar plantillas pero no conversión automática fiable.',
                ],
                [
                    'feature'      => 'aaa',
                    'mapping_type' => 'adapted',
                    'conversion_notes' => 'IOS: aaa new-model + radius-server. EXOS: configure radius server <idx> + enable radius. Ajustar IPs y shared-secret.',
                ],
                [
                    'feature'      => 'snmp',
                    'mapping_type' => 'direct',
                    'conversion_notes' => 'IOS: snmp-server community / snmp-server host. EXOS: configure snmp add community / configure snmp add trapreceiver. Sintaxis diferente, semántica igual.',
                ],
                [
                    'feature'      => 'ntp',
                    'mapping_type' => 'direct',
                    'conversion_notes' => 'IOS: ntp server <ip>. EXOS: configure ntp server add <ip> + enable ntp.',
                ],
                [
                    'feature'      => 'syslog',
                    'mapping_type' => 'direct',
                    'conversion_notes' => 'IOS: logging host <ip>. EXOS: configure syslog add <ip>:514 VR-Default local7 + enable syslog.',
                ],
                [
                    'feature'      => 'ssh',
                    'mapping_type' => 'direct',
                    'conversion_notes' => 'IOS: ip ssh version 2 + crypto key generate rsa. EXOS: enable ssh2 + configure ssh2 key.',
                ],
                [
                    'feature'      => 'hostname',
                    'mapping_type' => 'direct',
                    'conversion_notes' => 'IOS: hostname <name>. EXOS: configure snmp sysName "<name>".',
                ],
                [
                    'feature'      => 'qos',
                    'mapping_type' => 'adapted',
                    'conversion_notes' => 'IOS: mls qos / service-policy. EXOS: configure qos type 802.1p. Las políticas complejas requieren revisión manual.',
                    'limitations'  => 'QoS complejo con DSCP marking, shaping y policing requiere revisión manual en EXOS.',
                ],
            ];

            $this->insertEquivalences($entries, $ciscoIos, $exos, $featureMap, 'cisco-ios → extreme-exos');
        }

        // ── Cisco NX-OS → Extreme EXOS ──────────────────────────────────────
        if ($ciscoNxos) {
            $entries = [
                ['feature' => 'vlan',          'mapping_type' => 'direct',   'conversion_notes' => 'NX-OS: vlan <id> / name. EXOS: create vlan <NAME> tag <VID>.'],
                ['feature' => 'port-access',   'mapping_type' => 'adapted',  'conversion_notes' => 'NX-OS: switchport mode access. EXOS: configure vlan <NAME> add ports <PORT> untagged.'],
                ['feature' => 'port-trunk',    'mapping_type' => 'adapted',  'conversion_notes' => 'NX-OS: switchport mode trunk. EXOS: configure vlan <NAME> add ports <PORT> tagged por cada VLAN.'],
                ['feature' => 'lacp',          'mapping_type' => 'adapted',  'conversion_notes' => 'NX-OS: feature lacp + interface port-channel. EXOS: enable sharing con lacp.'],
                ['feature' => 'mlag',          'mapping_type' => 'adapted',  'conversion_notes' => 'NX-OS vPC → EXOS MLAG. El peer-link y keepalive requieren reconfiguración completa.', 'limitations' => 'La conversión de vPC a MLAG requiere rediseño del peer-link.'],
                ['feature' => 'stp-rstp',      'mapping_type' => 'adapted',  'conversion_notes' => 'NX-OS: spanning-tree mode rapid-pvst. EXOS: configure stpd s0 mode dot1w.'],
                ['feature' => 'routing-static','mapping_type' => 'direct',   'conversion_notes' => 'NX-OS: ip route. EXOS: configure iproute add.'],
                ['feature' => 'ospf',          'mapping_type' => 'adapted',  'conversion_notes' => 'NX-OS: feature ospf + router ospf. EXOS: create ospf area + configure ospf add vlan.'],
                ['feature' => 'snmp',          'mapping_type' => 'direct',   'conversion_notes' => 'NX-OS: snmp-server community. EXOS: configure snmp add community.'],
                ['feature' => 'ntp',           'mapping_type' => 'direct',   'conversion_notes' => 'NX-OS: ntp server. EXOS: configure ntp server add.'],
                ['feature' => 'syslog',        'mapping_type' => 'direct',   'conversion_notes' => 'NX-OS: logging server. EXOS: configure syslog add.'],
                ['feature' => 'ssh',           'mapping_type' => 'direct',   'conversion_notes' => 'NX-OS: feature ssh. EXOS: enable ssh2.'],
                ['feature' => 'hostname',      'mapping_type' => 'direct',   'conversion_notes' => 'NX-OS: hostname. EXOS: configure snmp sysName.'],
                ['feature' => 'aaa',           'mapping_type' => 'adapted',  'conversion_notes' => 'NX-OS: aaa + radius-server. EXOS: configure radius server.'],
                ['feature' => 'acl',           'mapping_type' => 'manual',   'conversion_notes' => 'NX-OS ACL → EXOS policy files. Requiere reescritura manual.'],
            ];

            $this->insertEquivalences($entries, $ciscoNxos, $exos, $featureMap, 'cisco-nxos → extreme-exos');
        }

        // ── Huawei VRP → Extreme EXOS ───────────────────────────────────────
        if ($huawei) {
            $entries = [
                ['feature' => 'vlan',          'mapping_type' => 'direct',  'conversion_notes' => 'Huawei: vlan <id> / description. EXOS: create vlan <NAME> tag <VID>.'],
                ['feature' => 'port-access',   'mapping_type' => 'adapted', 'conversion_notes' => 'Huawei: port link-type access + port default vlan. EXOS: configure vlan add ports untagged.'],
                ['feature' => 'port-trunk',    'mapping_type' => 'adapted', 'conversion_notes' => 'Huawei: port link-type trunk + port trunk allow-pass vlan. EXOS: configure vlan add ports tagged.'],
                ['feature' => 'lacp',          'mapping_type' => 'adapted', 'conversion_notes' => 'Huawei: interface Eth-Trunk + mode lacp. EXOS: enable sharing con lacp.'],
                ['feature' => 'mlag',          'mapping_type' => 'adapted', 'conversion_notes' => 'Huawei M-LAG → EXOS MLAG. Requiere reconfiguración del peer-link.'],
                ['feature' => 'stp-rstp',      'mapping_type' => 'adapted', 'conversion_notes' => 'Huawei: stp mode rstp. EXOS: configure stpd s0 mode dot1w.'],
                ['feature' => 'stp-mstp',      'mapping_type' => 'direct',  'conversion_notes' => 'MSTP es estándar en ambos. Ajustar sintaxis.'],
                ['feature' => 'routing-static','mapping_type' => 'direct',  'conversion_notes' => 'Huawei: ip route-static. EXOS: configure iproute add.'],
                ['feature' => 'ospf',          'mapping_type' => 'adapted', 'conversion_notes' => 'Huawei: ospf <pid> + area + network. EXOS: create ospf area + configure ospf add vlan.'],
                ['feature' => 'vrrp',          'mapping_type' => 'direct',  'conversion_notes' => 'Ambos usan VRRP estándar. Ajustar sintaxis.'],
                ['feature' => 'snmp',          'mapping_type' => 'direct',  'conversion_notes' => 'Huawei: snmp-agent community. EXOS: configure snmp add community.'],
                ['feature' => 'ntp',           'mapping_type' => 'direct',  'conversion_notes' => 'Huawei: ntp-service server. EXOS: configure ntp server add.'],
                ['feature' => 'syslog',        'mapping_type' => 'direct',  'conversion_notes' => 'Huawei: info-center loghost. EXOS: configure syslog add.'],
                ['feature' => 'hostname',      'mapping_type' => 'direct',  'conversion_notes' => 'Huawei: sysname. EXOS: configure snmp sysName.'],
                ['feature' => 'aaa',           'mapping_type' => 'adapted', 'conversion_notes' => 'Huawei: radius-server + aaa. EXOS: configure radius server.'],
                ['feature' => 'acl',           'mapping_type' => 'manual',  'conversion_notes' => 'Huawei ACL → EXOS policy files. Requiere reescritura manual.'],
            ];

            $this->insertEquivalences($entries, $huawei, $exos, $featureMap, 'huawei-vrp → extreme-exos');
        }
    }

    private function insertEquivalences(
        array $entries,
        int   $sourceId,
        int   $targetId,
        array $featureMap,
        string $label
    ): void {
        $count = 0;
        foreach ($entries as $entry) {
            $featureId = $featureMap[$entry['feature']] ?? null;
            if (! $featureId) {
                $this->command->warn("Feature '{$entry['feature']}' no encontrada");
                continue;
            }

            FeatureEquivalence::updateOrCreate(
                [
                    'feature_id'       => $featureId,
                    'source_vendor_id' => $sourceId,
                    'target_vendor_id' => $targetId,
                ],
                [
                    'mapping_type'     => $entry['mapping_type'],
                    'conversion_notes' => $entry['conversion_notes'] ?? null,
                    'limitations'      => $entry['limitations']      ?? null,
                    'active'           => true,
                ]
            );
            $count++;
        }

        $this->command->info("✓ Equivalencias {$label}: {$count}");
    }
}
