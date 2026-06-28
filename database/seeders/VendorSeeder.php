<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Vendor;
use Illuminate\Database\Seeder;

/**
 * Carga los fabricantes/SO soportados con sus patrones de detección.
 *
 * Los detection_patterns son arrays de regex aplicados al texto completo
 * de la configuración. El primero que coincida determina el vendor.
 *
 * Orden de evaluación sugerido (de más específico a más genérico):
 *   1. Huawei VRP    — sysname + característicos Huawei
 *   2. Cisco NX-OS   — feature nxos o prompt N[35789]K
 *   3. Cisco IOS/XE  — ip route / interface Gi
 *   4. Extreme EXOS  — configure vlan / ExtremeXOS
 *   5. Aruba OS-CX   — vlan + aruba-specific
 *   6. Juniper JunOS — set interfaces / junos
 */
class VendorSeeder extends Seeder
{
    public function run(): void
    {
        $vendors = [
            [
                'slug'               => 'cisco-ios',
                'name'               => 'Cisco IOS / IOS-XE',
                'os_family'          => 'ios',
                'detection_patterns' => [
                    '/^interface\s+(GigabitEthernet|FastEthernet|TenGigabitEthernet|HundredGigE)/m',
                    '/^ip\s+route\s+/m',
                    '/^spanning-tree\s+mode\s+/m',
                    '/Cisco\s+IOS/i',
                    '/^switchport\s+(mode|access|trunk)/m',
                ],
            ],
            [
                'slug'               => 'cisco-nxos',
                'name'               => 'Cisco NX-OS',
                'os_family'          => 'nxos',
                'detection_patterns' => [
                    '/^feature\s+(lacp|vpc|ospf|bgp|interface-vlan)/m',
                    '/Cisco\s+Nexus/i',
                    '/N[35789]K/i',
                    '/^vpc\s+domain/m',
                    '/^install\s+all/m',
                ],
            ],
            [
                'slug'               => 'huawei-vrp',
                'name'               => 'Huawei VRP',
                'os_family'          => 'vrp',
                'detection_patterns' => [
                    '/^sysname\s+/m',
                    '/Huawei\s+Versatile\s+Routing\s+Platform/i',
                    '/^interface\s+(GigabitEthernet|XGigabitEthernet|Eth-Trunk)\d/m',
                    '/^vlan\s+batch\s+/m',
                    '/^ospf\s+\d+\s+router-id/m',
                ],
            ],
            [
                'slug'               => 'extreme-exos',
                'name'               => 'Extreme Networks EXOS',
                'os_family'          => 'exos',
                'detection_patterns' => [
                    '/^configure\s+vlan\s+/m',
                    '/ExtremeXOS/i',
                    '/^create\s+vlan\s+/m',
                    '/^enable\s+sharing\s+/m',
                    '/^configure\s+stpd\s+/m',
                ],
            ],
            [
                'slug'               => 'aruba-oscx',
                'name'               => 'Aruba OS-CX',
                'os_family'          => 'oscx',
                'detection_patterns' => [
                    '/ArubaOS-CX/i',
                    '/^vlan\s+\d+\s*\n\s+name\s+/m',
                    '/^interface\s+(1\/\d+\/\d+|lag\s+\d+)/m',
                    '/^ip\s+route\s+\d+\.\d+\.\d+\.\d+\/\d+/m',
                ],
            ],
            [
                'slug'               => 'juniper-junos',
                'name'               => 'Juniper JunOS',
                'os_family'          => 'junos',
                'detection_patterns' => [
                    '/^set\s+interfaces\s+/m',
                    '/^set\s+vlans\s+/m',
                    '/JUNOS/i',
                    '/^set\s+routing-options\s+/m',
                    '/^set\s+protocols\s+(ospf|bgp|rstp)/m',
                ],
            ],
        ];

        foreach ($vendors as $data) {
            Vendor::updateOrCreate(
                ['slug' => $data['slug']],
                array_merge($data, ['active' => true])
            );
        }

        $this->command->info('✓ Vendors sembrados: ' . count($vendors));
    }
}
