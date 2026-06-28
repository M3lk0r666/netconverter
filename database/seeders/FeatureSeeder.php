<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Feature;
use Illuminate\Database\Seeder;

/**
 * Catálogo completo de funcionalidades de red (vendor-agnostic).
 * Estos slugs son la clave del modelo intermedio (Sprint 2).
 */
class FeatureSeeder extends Seeder
{
    public function run(): void
    {
        $features = [

            // ── Capa 2 ──────────────────────────────────────────────────────
            [
                'slug'        => 'vlan',
                'name'        => 'VLANs',
                'category'    => 'l2',
                'description' => 'Definición, nomenclatura y configuración de VLANs',
            ],
            [
                'slug'        => 'port-access',
                'name'        => 'Puertos de Acceso',
                'category'    => 'l2',
                'description' => 'Puertos configurados en modo access asignados a una VLAN',
            ],
            [
                'slug'        => 'port-trunk',
                'name'        => 'Puertos Trunk',
                'category'    => 'l2',
                'description' => 'Puertos troncales que transportan múltiples VLANs',
            ],
            [
                'slug'        => 'lacp',
                'name'        => 'LACP / Link Aggregation',
                'category'    => 'l2',
                'description' => 'Agregación de enlaces IEEE 802.3ad (LACP activo/pasivo y estático)',
            ],
            [
                'slug'        => 'mlag',
                'name'        => 'MLAG / Multi-Chassis LAG',
                'category'    => 'l2',
                'description' => 'LAG multi-chasis para alta disponibilidad (MLAG, vPC, VSS)',
            ],
            [
                'slug'        => 'stp-rstp',
                'name'        => 'STP / RSTP',
                'category'    => 'l2',
                'description' => 'Spanning Tree Protocol y Rapid STP (802.1D / 802.1w)',
            ],
            [
                'slug'        => 'stp-mstp',
                'name'        => 'MSTP',
                'category'    => 'l2',
                'description' => 'Multiple Spanning Tree Protocol (802.1s) con instancias y regiones',
            ],
            [
                'slug'        => 'port-security',
                'name'        => 'Port Security',
                'category'    => 'l2',
                'description' => 'Restricción de acceso por dirección MAC en puertos de acceso',
            ],
            [
                'slug'        => 'storm-control',
                'name'        => 'Storm Control',
                'category'    => 'l2',
                'description' => 'Control de tormentas broadcast/multicast/unicast por umbral',
            ],
            [
                'slug'        => 'lldp',
                'name'        => 'LLDP / CDP',
                'category'    => 'l2',
                'description' => 'Protocolos de descubrimiento de vecinos (802.1AB / CDP propietario)',
            ],
            [
                'slug'        => 'stacking',
                'name'        => 'Stacking / Apilado',
                'category'    => 'l2',
                'description' => 'Apilado de switches (SummitStack, StackWise, IRF)',
            ],

            // ── Capa 3 ──────────────────────────────────────────────────────
            [
                'slug'        => 'routing-static',
                'name'        => 'Rutas Estáticas',
                'category'    => 'l3',
                'description' => 'Configuración de rutas estáticas incluyendo ruta por defecto',
            ],
            [
                'slug'        => 'ospf',
                'name'        => 'OSPF',
                'category'    => 'l3',
                'description' => 'Open Shortest Path First — áreas, redistribución, autenticación',
            ],
            [
                'slug'        => 'bgp',
                'name'        => 'BGP',
                'category'    => 'l3',
                'description' => 'Border Gateway Protocol — eBGP, iBGP, políticas de rutas',
            ],
            [
                'slug'        => 'vrrp',
                'name'        => 'VRRP / HSRP',
                'category'    => 'l3',
                'description' => 'Redundancia de gateway (VRRP estándar, HSRP propietario Cisco)',
            ],
            [
                'slug'        => 'dhcp-relay',
                'name'        => 'DHCP Relay',
                'category'    => 'l3',
                'description' => 'Reenvío de peticiones DHCP al servidor centralizado',
            ],
            [
                'slug'        => 'vrf',
                'name'        => 'VRF',
                'category'    => 'l3',
                'description' => 'Virtual Routing and Forwarding — segmentación de tablas de rutas',
            ],
            [
                'slug'        => 'svi',
                'name'        => 'Interfaces SVI / VLAN',
                'category'    => 'l3',
                'description' => 'Interfaces virtuales de capa 3 asociadas a VLANs (SVI / IRB)',
            ],

            // ── Seguridad ───────────────────────────────────────────────────
            [
                'slug'        => 'acl',
                'name'        => 'ACLs',
                'category'    => 'security',
                'description' => 'Listas de control de acceso (estándar, extendida, nombrada)',
            ],
            [
                'slug'        => 'aaa',
                'name'        => 'AAA / RADIUS / TACACS+',
                'category'    => 'security',
                'description' => 'Autenticación, autorización y auditoría centralizada',
            ],

            // ── Gestión ─────────────────────────────────────────────────────
            [
                'slug'        => 'snmp',
                'name'        => 'SNMP',
                'category'    => 'management',
                'description' => 'Simple Network Management Protocol v2c/v3 — comunidades, traps',
            ],
            [
                'slug'        => 'ntp',
                'name'        => 'NTP',
                'category'    => 'management',
                'description' => 'Sincronización de tiempo con servidor NTP',
            ],
            [
                'slug'        => 'syslog',
                'name'        => 'Syslog',
                'category'    => 'management',
                'description' => 'Envío de logs a servidor remoto con nivel de severidad',
            ],
            [
                'slug'        => 'ssh',
                'name'        => 'SSH / Gestión remota',
                'category'    => 'management',
                'description' => 'Acceso remoto seguro SSH v2, VTY lines, timeout',
            ],
            [
                'slug'        => 'hostname',
                'name'        => 'Hostname / Banner',
                'category'    => 'management',
                'description' => 'Nombre del dispositivo y mensajes de banner de inicio',
            ],

            // ── QoS ─────────────────────────────────────────────────────────
            [
                'slug'        => 'qos',
                'name'        => 'QoS / 802.1p',
                'category'    => 'qos',
                'description' => 'Calidad de servicio — marcado, clasificación, colas de prioridad',
            ],
        ];

        foreach ($features as $data) {
            Feature::updateOrCreate(
                ['slug' => $data['slug']],
                array_merge($data, ['active' => true])
            );
        }

        $this->command->info('✓ Features sembradas: ' . count($features));
    }
}
