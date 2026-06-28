<?php

declare(strict_types=1);

namespace App\Services\ConfigBuilder;

use App\NetworkModel\NetworkDevice;
use App\NetworkModel\Entities\{
    VLAN,
    NetworkInterface,
    Route,
    ManagementConfig,
    STPConfig,
    ServiceConfig,
};

/**
 * Convierte el form_data del wizard en un NetworkDevice neutral.
 *
 * Permite usar MigrationAuditor para validar que la config generada
 * implementa efectivamente lo que el ingeniero solicitó en el formulario.
 */
class FormDataToNetworkDevice
{
    public function map(array $formData): NetworkDevice
    {
        $system  = $formData['system']  ?? [];
        $vlans   = $formData['vlans']   ?? [];
        $assigns = $formData['port_assignments'] ?? [];
        $routing = $formData['routing'] ?? [];
        $users   = $formData['users']   ?? [];
        $stp     = $formData['stp']     ?? [];
        $services = $formData['services'] ?? [];
        $security = $formData['security'] ?? [];

        $device = new NetworkDevice(
            hostname:       $system['sysname'] ?? '',
            detectedVendor: 'extreme-exos',
            role:           'access',
        );

        // ── Management ────────────────────────────────────────────
        $localUsers = [];
        foreach ($users as $u) {
            if (!empty($u['username'])) {
                $localUsers[$u['username']] = $u['role'] ?? 'user';
            }
        }
        $device->management = new ManagementConfig(
            hostname:   $system['sysname']   ?? '',
            localUsers: $localUsers,
        );

        // ── VLANs ─────────────────────────────────────────────────
        foreach ($vlans as $v) {
            if (empty($v['tag'])) continue;
            $device->vlans[] = new VLAN(
                id:   (int) $v['tag'],
                name: $v['name'] ?? "VLAN{$v['tag']}",
            );
        }

        // ── Interfaces desde asignaciones de puerto ────────────────
        // Agrupamos por VLAN para generar interfaces representativas
        $vlanMap = [];
        foreach ($vlans as $v) {
            $vlanMap[$v['name'] ?? ''] = (int) ($v['tag'] ?? 0);
        }

        foreach ($assigns as $assign) {
            $vlanName = $assign['vlan']  ?? '';
            $ports    = $assign['ports'] ?? '';
            $mode     = $assign['mode']  ?? 'untagged';

            if (empty($ports) || empty($vlanName)) continue;

            $vlanId   = $vlanMap[$vlanName] ?? 0;
            $ifMode   = ($mode === 'tagged') ? 'trunk' : 'access';

            // Expandir rangos a lista de puertos individuales
            foreach ($this->expandPorts($ports) as $port) {
                $iface = new NetworkInterface(
                    name:       "Port{$port}",
                    mode:       $ifMode,
                    accessVlan: $ifMode === 'access' ? $vlanId : null,
                );
                if ($ifMode === 'trunk' && $vlanId > 0) {
                    $iface->trunkAllowedVlans[] = $vlanId;
                }
                $device->interfaces[] = $iface;
            }
        }

        // ── SVIs (VLANs con IP) ───────────────────────────────────
        foreach ($vlans as $v) {
            if (empty($v['ip'])) continue;

            $svi = new NetworkInterface(
                name: "Vlan{$v['tag']}",
                mode: 'svi',
            );
            $mask   = $v['mask'] ?? '255.255.255.0';
            $prefix = $this->maskToPrefix($mask);
            $svi->ipAddresses[] = ['ip' => $v['ip'], 'prefix' => $prefix];
            $device->interfaces[] = $svi;
        }

        // ── Rutas ─────────────────────────────────────────────────
        if (!empty($routing['default_gateway'])) {
            $device->routes[] = new Route(
                type:    'default',
                prefix:  '0.0.0.0',
                mask:    '0.0.0.0',
                nextHop: $routing['default_gateway'],
            );
        }

        // ── STP ───────────────────────────────────────────────────
        if (!empty($stp['enabled'])) {
            $device->stp = new STPConfig(
                mode: $stp['mode'] ?? 'rstp',
            );
        }

        // ── Servicios ─────────────────────────────────────────────
        if (!empty($services['syslog_server'])) {
            $device->services[] = ServiceConfig::syslog(
                hosts: [$services['syslog_server']],
            );
        }
        if (!empty($services['ntp_primary'])) {
            $ntpServers = array_filter([
                $services['ntp_primary']   ?? null,
                $services['ntp_secondary'] ?? null,
            ]);
            $device->services[] = ServiceConfig::ntp(servers: array_values($ntpServers));
        }
        if (!empty($security['ssh2'])) {
            $device->services[] = ServiceConfig::ssh(version: 2, enabled: true);
        }

        return $device;
    }

    // ── Helpers ───────────────────────────────────────────────────

    /**
     * Convierte notación EXOS "1-5,8,10-15" a array de enteros.
     *
     * @return int[]
     */
    private function expandPorts(string $ports): array
    {
        $result = [];
        foreach (explode(',', $ports) as $segment) {
            $segment = trim($segment);
            if (str_contains($segment, '-')) {
                [$from, $to] = explode('-', $segment, 2);
                for ($i = (int) $from; $i <= (int) $to; $i++) {
                    $result[] = $i;
                }
            } elseif (is_numeric($segment)) {
                $result[] = (int) $segment;
            }
        }
        return $result;
    }

    /** Convierte máscara decimal a prefijo CIDR */
    private function maskToPrefix(string $mask): int
    {
        $prefix = 0;
        foreach (explode('.', $mask) as $octet) {
            $prefix += substr_count(decbin((int) $octet), '1');
        }
        return $prefix;
    }
}
