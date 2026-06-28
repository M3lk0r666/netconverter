<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Feature;
use App\Models\Vendor;
use App\Models\VendorFeature;
use Illuminate\Database\Seeder;

/**
 * Documenta el soporte de cada feature por vendor.
 *
 * Estructura por entrada:
 *   vendor   → slug del vendor
 *   feature  → slug de la feature
 *   supported → bool (false = no soportada / workaround requerido)
 *   limitations → string con la limitación conocida (null si no hay)
 *   notes       → notas adicionales para el LLM al generar la config destino
 */
class VendorFeatureSeeder extends Seeder
{
    public function run(): void
    {
        // Pre-cargar maps slug→id para evitar N+1 queries
        $vendorMap  = Vendor::pluck('id', 'slug')->toArray();
        $featureMap = Feature::pluck('id', 'slug')->toArray();

        $entries = [

            // ── Extreme EXOS ────────────────────────────────────────────────
            ['vendor' => 'extreme-exos', 'feature' => 'vlan',         'supported' => true],
            ['vendor' => 'extreme-exos', 'feature' => 'port-access',  'supported' => true],
            ['vendor' => 'extreme-exos', 'feature' => 'port-trunk',   'supported' => true],
            ['vendor' => 'extreme-exos', 'feature' => 'lacp',         'supported' => true],
            [
                'vendor'    => 'extreme-exos',
                'feature'   => 'mlag',
                'supported' => true,
                'notes'     => 'EXOS implementa MLAG nativo. Requiere ISC (inter-switch connection) y peer-link configurado.',
            ],
            ['vendor' => 'extreme-exos', 'feature' => 'stp-rstp', 'supported' => true],
            ['vendor' => 'extreme-exos', 'feature' => 'stp-mstp', 'supported' => true],
            [
                'vendor'      => 'extreme-exos',
                'feature'     => 'port-security',
                'supported'   => true,
                'limitations' => 'EXOS soporta límite de MACs por puerto (MAC limiting), pero NO soporta sticky-MAC ni shutdown automático. Usar "configure port <port> mac-limit <n>" como equivalente.',
            ],
            ['vendor' => 'extreme-exos', 'feature' => 'storm-control', 'supported' => true],
            ['vendor' => 'extreme-exos', 'feature' => 'lldp',          'supported' => true],
            [
                'vendor'   => 'extreme-exos',
                'feature'  => 'stacking',
                'supported'=> true,
                'notes'    => 'EXOS usa SummitStack. Los slots se denominan slot:port (ej: 1:1, 2:1).',
            ],
            ['vendor' => 'extreme-exos', 'feature' => 'routing-static', 'supported' => true],
            ['vendor' => 'extreme-exos', 'feature' => 'ospf',           'supported' => true],
            [
                'vendor'      => 'extreme-exos',
                'feature'     => 'bgp',
                'supported'   => true,
                'limitations' => 'Requiere licencia Advanced Edge o superior en algunos modelos.',
            ],
            ['vendor' => 'extreme-exos', 'feature' => 'vrrp',      'supported' => true],
            ['vendor' => 'extreme-exos', 'feature' => 'dhcp-relay', 'supported' => true],
            [
                'vendor'      => 'extreme-exos',
                'feature'     => 'vrf',
                'supported'   => true,
                'limitations' => 'EXOS usa "Virtual Router" (VR). VR-Default y VR-Mgmt son predefinidos. VRFs personalizados tienen capacidad limitada vs. Cisco.',
                'notes'       => 'Usar "create virtual-router <VR-NAME>" y "configure iproute add <prefix> <mask> <nexthop> vr <VR-NAME>".',
            ],
            ['vendor' => 'extreme-exos', 'feature' => 'svi',        'supported' => true],
            [
                'vendor'      => 'extreme-exos',
                'feature'     => 'acl',
                'supported'   => true,
                'limitations' => 'EXOS usa archivos de política (.pol). No hay ACL numeradas como en IOS. Sintaxis completamente diferente.',
                'notes'       => 'Las ACLs se definen en archivos .pol con sintaxis "entry <NAME> { if { ... } then { ... } }". Se aplican con "configure access-list <file.pol> ports <port-list>|vlan <vlan>".',
            ],
            ['vendor' => 'extreme-exos', 'feature' => 'aaa',     'supported' => true],
            ['vendor' => 'extreme-exos', 'feature' => 'snmp',    'supported' => true],
            ['vendor' => 'extreme-exos', 'feature' => 'ntp',     'supported' => true],
            ['vendor' => 'extreme-exos', 'feature' => 'syslog',  'supported' => true],
            ['vendor' => 'extreme-exos', 'feature' => 'ssh',     'supported' => true],
            ['vendor' => 'extreme-exos', 'feature' => 'hostname','supported' => true],
            ['vendor' => 'extreme-exos', 'feature' => 'qos',     'supported' => true],

            // ── Cisco IOS / IOS-XE ──────────────────────────────────────────
            ['vendor' => 'cisco-ios', 'feature' => 'vlan',          'supported' => true],
            ['vendor' => 'cisco-ios', 'feature' => 'port-access',   'supported' => true],
            ['vendor' => 'cisco-ios', 'feature' => 'port-trunk',    'supported' => true],
            ['vendor' => 'cisco-ios', 'feature' => 'lacp',          'supported' => true],
            [
                'vendor'      => 'cisco-ios',
                'feature'     => 'mlag',
                'supported'   => false,
                'limitations' => 'Cisco IOS no tiene MLAG nativo. Usa VSS (6500/6800) o StackWise Virtual. En IOS-XE Catalyst se usa StackWise.',
            ],
            ['vendor' => 'cisco-ios', 'feature' => 'stp-rstp',     'supported' => true],
            ['vendor' => 'cisco-ios', 'feature' => 'stp-mstp',     'supported' => true],
            ['vendor' => 'cisco-ios', 'feature' => 'port-security', 'supported' => true],
            ['vendor' => 'cisco-ios', 'feature' => 'storm-control', 'supported' => true],
            ['vendor' => 'cisco-ios', 'feature' => 'lldp',          'supported' => true],
            ['vendor' => 'cisco-ios', 'feature' => 'stacking',      'supported' => true],
            ['vendor' => 'cisco-ios', 'feature' => 'routing-static','supported' => true],
            ['vendor' => 'cisco-ios', 'feature' => 'ospf',          'supported' => true],
            ['vendor' => 'cisco-ios', 'feature' => 'bgp',           'supported' => true],
            ['vendor' => 'cisco-ios', 'feature' => 'vrrp',          'supported' => true],
            ['vendor' => 'cisco-ios', 'feature' => 'dhcp-relay',    'supported' => true],
            ['vendor' => 'cisco-ios', 'feature' => 'vrf',           'supported' => true],
            ['vendor' => 'cisco-ios', 'feature' => 'svi',           'supported' => true],
            ['vendor' => 'cisco-ios', 'feature' => 'acl',           'supported' => true],
            ['vendor' => 'cisco-ios', 'feature' => 'aaa',           'supported' => true],
            ['vendor' => 'cisco-ios', 'feature' => 'snmp',          'supported' => true],
            ['vendor' => 'cisco-ios', 'feature' => 'ntp',           'supported' => true],
            ['vendor' => 'cisco-ios', 'feature' => 'syslog',        'supported' => true],
            ['vendor' => 'cisco-ios', 'feature' => 'ssh',           'supported' => true],
            ['vendor' => 'cisco-ios', 'feature' => 'hostname',      'supported' => true],
            ['vendor' => 'cisco-ios', 'feature' => 'qos',           'supported' => true],

            // ── Cisco NX-OS ─────────────────────────────────────────────────
            ['vendor' => 'cisco-nxos', 'feature' => 'vlan',           'supported' => true],
            ['vendor' => 'cisco-nxos', 'feature' => 'port-access',    'supported' => true],
            ['vendor' => 'cisco-nxos', 'feature' => 'port-trunk',     'supported' => true],
            ['vendor' => 'cisco-nxos', 'feature' => 'lacp',           'supported' => true],
            [
                'vendor'   => 'cisco-nxos',
                'feature'  => 'mlag',
                'supported'=> true,
                'notes'    => 'NX-OS implementa vPC (Virtual Port Channel) como MLAG. Requiere vPC domain y peer-link.',
            ],
            ['vendor' => 'cisco-nxos', 'feature' => 'stp-rstp',      'supported' => true],
            ['vendor' => 'cisco-nxos', 'feature' => 'stp-mstp',      'supported' => true],
            ['vendor' => 'cisco-nxos', 'feature' => 'port-security',  'supported' => true],
            ['vendor' => 'cisco-nxos', 'feature' => 'storm-control',  'supported' => true],
            ['vendor' => 'cisco-nxos', 'feature' => 'lldp',           'supported' => true],
            ['vendor' => 'cisco-nxos', 'feature' => 'stacking',       'supported' => false, 'limitations' => 'NX-OS no usa stacking tradicional. Usa vPC o Fabric Extenders (FEX).'],
            ['vendor' => 'cisco-nxos', 'feature' => 'routing-static', 'supported' => true],
            ['vendor' => 'cisco-nxos', 'feature' => 'ospf',           'supported' => true],
            ['vendor' => 'cisco-nxos', 'feature' => 'bgp',            'supported' => true],
            ['vendor' => 'cisco-nxos', 'feature' => 'vrrp',           'supported' => true],
            ['vendor' => 'cisco-nxos', 'feature' => 'dhcp-relay',     'supported' => true],
            ['vendor' => 'cisco-nxos', 'feature' => 'vrf',            'supported' => true],
            ['vendor' => 'cisco-nxos', 'feature' => 'svi',            'supported' => true],
            ['vendor' => 'cisco-nxos', 'feature' => 'acl',            'supported' => true],
            ['vendor' => 'cisco-nxos', 'feature' => 'aaa',            'supported' => true],
            ['vendor' => 'cisco-nxos', 'feature' => 'snmp',           'supported' => true],
            ['vendor' => 'cisco-nxos', 'feature' => 'ntp',            'supported' => true],
            ['vendor' => 'cisco-nxos', 'feature' => 'syslog',         'supported' => true],
            ['vendor' => 'cisco-nxos', 'feature' => 'ssh',            'supported' => true],
            ['vendor' => 'cisco-nxos', 'feature' => 'hostname',       'supported' => true],
            ['vendor' => 'cisco-nxos', 'feature' => 'qos',            'supported' => true],

            // ── Huawei VRP ──────────────────────────────────────────────────
            ['vendor' => 'huawei-vrp', 'feature' => 'vlan',           'supported' => true],
            ['vendor' => 'huawei-vrp', 'feature' => 'port-access',    'supported' => true],
            ['vendor' => 'huawei-vrp', 'feature' => 'port-trunk',     'supported' => true],
            ['vendor' => 'huawei-vrp', 'feature' => 'lacp',           'supported' => true],
            [
                'vendor'   => 'huawei-vrp',
                'feature'  => 'mlag',
                'supported'=> true,
                'notes'    => 'Huawei usa M-LAG (con Eth-Trunk entre chasis). Requiere DFS group y peer-link.',
            ],
            ['vendor' => 'huawei-vrp', 'feature' => 'stp-rstp',      'supported' => true],
            ['vendor' => 'huawei-vrp', 'feature' => 'stp-mstp',      'supported' => true],
            ['vendor' => 'huawei-vrp', 'feature' => 'port-security',  'supported' => true],
            ['vendor' => 'huawei-vrp', 'feature' => 'storm-control',  'supported' => true],
            ['vendor' => 'huawei-vrp', 'feature' => 'lldp',           'supported' => true],
            [
                'vendor'   => 'huawei-vrp',
                'feature'  => 'stacking',
                'supported'=> true,
                'notes'    => 'Huawei usa iStack (CSS en chasis grandes). Los miembros usan slot:<port>.',
            ],
            ['vendor' => 'huawei-vrp', 'feature' => 'routing-static', 'supported' => true],
            ['vendor' => 'huawei-vrp', 'feature' => 'ospf',           'supported' => true],
            ['vendor' => 'huawei-vrp', 'feature' => 'bgp',            'supported' => true],
            ['vendor' => 'huawei-vrp', 'feature' => 'vrrp',           'supported' => true],
            ['vendor' => 'huawei-vrp', 'feature' => 'dhcp-relay',     'supported' => true],
            ['vendor' => 'huawei-vrp', 'feature' => 'vrf',            'supported' => true],
            ['vendor' => 'huawei-vrp', 'feature' => 'svi',            'supported' => true],
            ['vendor' => 'huawei-vrp', 'feature' => 'acl',            'supported' => true],
            ['vendor' => 'huawei-vrp', 'feature' => 'aaa',            'supported' => true],
            ['vendor' => 'huawei-vrp', 'feature' => 'snmp',           'supported' => true],
            ['vendor' => 'huawei-vrp', 'feature' => 'ntp',            'supported' => true],
            ['vendor' => 'huawei-vrp', 'feature' => 'syslog',         'supported' => true],
            ['vendor' => 'huawei-vrp', 'feature' => 'ssh',            'supported' => true],
            ['vendor' => 'huawei-vrp', 'feature' => 'hostname',       'supported' => true],
            ['vendor' => 'huawei-vrp', 'feature' => 'qos',            'supported' => true],

            // ── Aruba OS-CX ─────────────────────────────────────────────────
            ['vendor' => 'aruba-oscx', 'feature' => 'vlan',           'supported' => true],
            ['vendor' => 'aruba-oscx', 'feature' => 'port-access',    'supported' => true],
            ['vendor' => 'aruba-oscx', 'feature' => 'port-trunk',     'supported' => true],
            ['vendor' => 'aruba-oscx', 'feature' => 'lacp',           'supported' => true],
            ['vendor' => 'aruba-oscx', 'feature' => 'mlag',           'supported' => true, 'notes' => 'Aruba OS-CX usa VSX (Virtual Switching Extension) como MLAG.'],
            ['vendor' => 'aruba-oscx', 'feature' => 'stp-rstp',       'supported' => true],
            ['vendor' => 'aruba-oscx', 'feature' => 'stp-mstp',       'supported' => true],
            ['vendor' => 'aruba-oscx', 'feature' => 'port-security',  'supported' => true],
            ['vendor' => 'aruba-oscx', 'feature' => 'storm-control',  'supported' => true],
            ['vendor' => 'aruba-oscx', 'feature' => 'lldp',           'supported' => true],
            ['vendor' => 'aruba-oscx', 'feature' => 'stacking',       'supported' => false, 'limitations' => 'Aruba OS-CX no usa stacking. Usa VSX para alta disponibilidad.'],
            ['vendor' => 'aruba-oscx', 'feature' => 'routing-static', 'supported' => true],
            ['vendor' => 'aruba-oscx', 'feature' => 'ospf',           'supported' => true],
            ['vendor' => 'aruba-oscx', 'feature' => 'bgp',            'supported' => true],
            ['vendor' => 'aruba-oscx', 'feature' => 'vrrp',           'supported' => true],
            ['vendor' => 'aruba-oscx', 'feature' => 'dhcp-relay',     'supported' => true],
            ['vendor' => 'aruba-oscx', 'feature' => 'vrf',            'supported' => true],
            ['vendor' => 'aruba-oscx', 'feature' => 'svi',            'supported' => true],
            ['vendor' => 'aruba-oscx', 'feature' => 'acl',            'supported' => true],
            ['vendor' => 'aruba-oscx', 'feature' => 'aaa',            'supported' => true],
            ['vendor' => 'aruba-oscx', 'feature' => 'snmp',           'supported' => true],
            ['vendor' => 'aruba-oscx', 'feature' => 'ntp',            'supported' => true],
            ['vendor' => 'aruba-oscx', 'feature' => 'syslog',         'supported' => true],
            ['vendor' => 'aruba-oscx', 'feature' => 'ssh',            'supported' => true],
            ['vendor' => 'aruba-oscx', 'feature' => 'hostname',       'supported' => true],
            ['vendor' => 'aruba-oscx', 'feature' => 'qos',            'supported' => true],

            // ── Juniper JunOS ───────────────────────────────────────────────
            ['vendor' => 'juniper-junos', 'feature' => 'vlan',           'supported' => true],
            ['vendor' => 'juniper-junos', 'feature' => 'port-access',    'supported' => true],
            ['vendor' => 'juniper-junos', 'feature' => 'port-trunk',     'supported' => true],
            ['vendor' => 'juniper-junos', 'feature' => 'lacp',           'supported' => true],
            ['vendor' => 'juniper-junos', 'feature' => 'mlag',           'supported' => true, 'notes' => 'Juniper usa MC-LAG con ICL (Inter-Chassis Link).'],
            ['vendor' => 'juniper-junos', 'feature' => 'stp-rstp',       'supported' => true],
            ['vendor' => 'juniper-junos', 'feature' => 'stp-mstp',       'supported' => true],
            ['vendor' => 'juniper-junos', 'feature' => 'port-security',  'supported' => true],
            ['vendor' => 'juniper-junos', 'feature' => 'storm-control',  'supported' => true],
            ['vendor' => 'juniper-junos', 'feature' => 'lldp',           'supported' => true],
            ['vendor' => 'juniper-junos', 'feature' => 'stacking',       'supported' => true, 'notes' => 'Juniper usa Virtual Chassis (EX series).'],
            ['vendor' => 'juniper-junos', 'feature' => 'routing-static', 'supported' => true],
            ['vendor' => 'juniper-junos', 'feature' => 'ospf',           'supported' => true],
            ['vendor' => 'juniper-junos', 'feature' => 'bgp',            'supported' => true],
            ['vendor' => 'juniper-junos', 'feature' => 'vrrp',           'supported' => true],
            ['vendor' => 'juniper-junos', 'feature' => 'dhcp-relay',     'supported' => true],
            ['vendor' => 'juniper-junos', 'feature' => 'vrf',            'supported' => true],
            ['vendor' => 'juniper-junos', 'feature' => 'svi',            'supported' => true],
            ['vendor' => 'juniper-junos', 'feature' => 'acl',            'supported' => true],
            ['vendor' => 'juniper-junos', 'feature' => 'aaa',            'supported' => true],
            ['vendor' => 'juniper-junos', 'feature' => 'snmp',           'supported' => true],
            ['vendor' => 'juniper-junos', 'feature' => 'ntp',            'supported' => true],
            ['vendor' => 'juniper-junos', 'feature' => 'syslog',         'supported' => true],
            ['vendor' => 'juniper-junos', 'feature' => 'ssh',            'supported' => true],
            ['vendor' => 'juniper-junos', 'feature' => 'hostname',       'supported' => true],
            ['vendor' => 'juniper-junos', 'feature' => 'qos',            'supported' => true],
        ];

        $count = 0;
        foreach ($entries as $entry) {
            $vendorId  = $vendorMap[$entry['vendor']]  ?? null;
            $featureId = $featureMap[$entry['feature']] ?? null;

            if (! $vendorId || ! $featureId) {
                $this->command->warn("Skipping: {$entry['vendor']} / {$entry['feature']} — ID no encontrado");
                continue;
            }

            VendorFeature::updateOrCreate(
                ['vendor_id' => $vendorId, 'feature_id' => $featureId],
                [
                    'supported'   => $entry['supported']   ?? true,
                    'limitations' => $entry['limitations'] ?? null,
                    'notes'       => $entry['notes']       ?? null,
                ]
            );
            $count++;
        }

        $this->command->info("✓ VendorFeatures sembradas: {$count}");
    }
}
