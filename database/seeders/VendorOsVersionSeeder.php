<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Vendor;
use App\Models\VendorOsVersion;
use Illuminate\Database\Seeder;

/**
 * Versiones de OS relevantes para cada fabricante.
 *
 * Se registran solo versiones representativas que tienen
 * impacto en el comportamiento de conversión.
 */
class VendorOsVersionSeeder extends Seeder
{
    public function run(): void
    {
        $vendors = Vendor::pluck('id', 'slug')->toArray();

        $versions = [

            // ─── Cisco IOS ────────────────────────────────────────────
            [
                'vendor_id'      => $vendors['cisco-ios']       ?? null,
                'version_string' => '12.2',
                'version_major'  => 12,
                'version_minor'  => 2,
                'release_date'   => '2001-01-01',
                'end_of_support' => '2016-06-30',
                'is_lts'         => false,
                'feature_notes'  => ['note' => 'Legacy IOS — sin VRF definition, usa ip vrf'],
            ],
            [
                'vendor_id'      => $vendors['cisco-ios']       ?? null,
                'version_string' => '15.2',
                'version_major'  => 15,
                'version_minor'  => 2,
                'release_date'   => '2012-01-01',
                'end_of_support' => '2022-12-31',
                'is_lts'         => true,
                'feature_notes'  => ['added' => ['vrf_definition', 'mstp', 'ip_sla']],
            ],
            [
                'vendor_id'      => $vendors['cisco-ios']       ?? null,
                'version_string' => '15.4',
                'version_major'  => 15,
                'version_minor'  => 4,
                'release_date'   => '2014-01-01',
                'end_of_support' => '2024-12-31',
                'is_lts'         => true,
                'feature_notes'  => ['added' => ['snmpv3_enhanced', 'isis']],
            ],

            // ─── Cisco IOS-XE ─────────────────────────────────────────
            [
                'vendor_id'      => $vendors['cisco-iosxe']     ?? $vendors['cisco-ios'] ?? null,
                'version_string' => '16.9',
                'version_major'  => 16,
                'version_minor'  => 9,
                'release_date'   => '2018-01-01',
                'is_lts'         => true,
                'feature_notes'  => ['added' => ['restconf', 'netconf', 'yang_models']],
            ],
            [
                'vendor_id'      => $vendors['cisco-iosxe']     ?? $vendors['cisco-ios'] ?? null,
                'version_string' => '17.3',
                'version_major'  => 17,
                'version_minor'  => 3,
                'release_date'   => '2020-09-01',
                'is_lts'         => true,
                'feature_notes'  => ['added' => ['evpn', 'lisp'], 'changed' => ['bgp_session_group']],
            ],
            [
                'vendor_id'      => $vendors['cisco-iosxe']     ?? $vendors['cisco-ios'] ?? null,
                'version_string' => '17.9',
                'version_major'  => 17,
                'version_minor'  => 9,
                'release_date'   => '2023-01-01',
                'is_lts'         => true,
                'feature_notes'  => ['note' => 'Versión LTS recomendada para Catalyst 9000'],
            ],

            // ─── Extreme EXOS ─────────────────────────────────────────
            [
                'vendor_id'      => $vendors['extreme-exos']    ?? null,
                'version_string' => '22.7',
                'version_major'  => 22,
                'version_minor'  => 7,
                'release_date'   => '2017-01-01',
                'end_of_support' => '2022-01-01',
                'is_lts'         => false,
                'feature_notes'  => ['note' => 'Legacy — sin soporte VRRP v3'],
            ],
            [
                'vendor_id'      => $vendors['extreme-exos']    ?? null,
                'version_string' => '30.7',
                'version_major'  => 30,
                'version_minor'  => 7,
                'release_date'   => '2020-01-01',
                'is_lts'         => false,
                'feature_notes'  => ['added' => ['vrrp_v3', 'bgp_evpn_basic']],
            ],
            [
                'vendor_id'      => $vendors['extreme-exos']    ?? null,
                'version_string' => '32.1',
                'version_major'  => 32,
                'version_minor'  => 1,
                'release_date'   => '2022-06-01',
                'is_lts'         => true,
                'feature_notes'  => [
                    'added'   => ['bgp_prefix_independent_convergence', 'netconf'],
                    'changed' => ['stpd_defaults_rstp'],
                    'note'    => 'Versión LTS recomendada como destino de migración',
                ],
            ],
            [
                'vendor_id'      => $vendors['extreme-exos']    ?? null,
                'version_string' => '32.5',
                'version_major'  => 32,
                'version_minor'  => 5,
                'release_date'   => '2023-09-01',
                'is_lts'         => false,
                'feature_notes'  => ['added' => ['enhanced_qos_meter', 'ptp_improvements']],
            ],

            // ─── Aruba OS-CX ──────────────────────────────────────────
            [
                'vendor_id'      => $vendors['aruba-oscx']      ?? null,
                'version_string' => '10.8',
                'version_major'  => 10,
                'version_minor'  => 8,
                'release_date'   => '2021-01-01',
                'is_lts'         => false,
                'feature_notes'  => ['added' => ['vxlan', 'evpn_symmetric']],
            ],
            [
                'vendor_id'      => $vendors['aruba-oscx']      ?? null,
                'version_string' => '10.10',
                'version_major'  => 10,
                'version_minor'  => 10,
                'release_date'   => '2022-06-01',
                'is_lts'         => true,
                'feature_notes'  => [
                    'added'   => ['mclag_isl_failover_enhanced', 'bgp_graceful_restart'],
                    'note'    => 'Versión LTS — destino recomendado para migraciones Cisco→Aruba',
                ],
            ],
            [
                'vendor_id'      => $vendors['aruba-oscx']      ?? null,
                'version_string' => '10.13',
                'version_major'  => 10,
                'version_minor'  => 13,
                'release_date'   => '2024-01-01',
                'is_lts'         => false,
                'feature_notes'  => ['added' => ['ai_insights_integration', 'ipv6_srv6']],
            ],

            // ─── Huawei VRP ───────────────────────────────────────────
            [
                'vendor_id'      => $vendors['huawei-vrp']      ?? null,
                'version_string' => 'V200R003',
                'version_major'  => 200,
                'version_minor'  => 3,
                'release_date'   => '2016-01-01',
                'is_lts'         => false,
                'feature_notes'  => ['note' => 'VRP legado — CLI diferente a V200R010+'],
            ],
            [
                'vendor_id'      => $vendors['huawei-vrp']      ?? null,
                'version_string' => 'V200R010',
                'version_major'  => 200,
                'version_minor'  => 10,
                'release_date'   => '2020-01-01',
                'is_lts'         => true,
                'feature_notes'  => ['added' => ['evpn', 'segment_routing', 'netconf_yang']],
            ],
        ];

        foreach ($versions as $data) {
            if ($data['vendor_id'] === null) continue;

            VendorOsVersion::firstOrCreate(
                ['vendor_id' => $data['vendor_id'], 'version_string' => $data['version_string']],
                $data
            );
        }
    }
}
