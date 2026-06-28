<?php

declare(strict_types=1);

namespace App\Parsers;

use App\NetworkModel\NetworkDevice;
use App\Parsers\Contracts\ConfigParserInterface;
use App\Parsers\Concerns\ExpandsVlanRanges;

/**
 * Parser para configuraciones Aruba OS-CX (ArubaOS-CX / AOS-CX).
 *
 * Sprint 5: Implementación completa.
 * Sprint 2: Stub con detección funcional.
 *
 * AOS-CX tiene sintaxis similar a IOS pero con diferencias:
 *   - `interface 1/1/1` en lugar de `interface Gi1/0/1`
 *   - `vlan 1` sin `vlan database`
 *   - `router ospf <area>` en lugar de `router ospf <pid>`
 *   - Soporte nativo VSX (Virtual Switching Extension) equivalente a MLAG
 */
class ArubaOSCXParser implements ConfigParserInterface
{
    use ExpandsVlanRanges;

    public static function detect(string $rawConfig): bool
    {
        $patterns = [
            '/^interface\s+\d+\/\d+\/\d+\b/m',          // 1/1/1 format
            '/^vsx\s+(enable|peer|primary|secondary)/m',  // VSX (Aruba-specific)
            '/^lacp\s+(mode|timeout)\s+/m',
            '/^ntp\s+server\s+/m',
            '/^router\s+ospf\s+\d+\s+area\s+/m',
            '/^system\s+location\s+/m',
        ];

        $score = 0;
        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $rawConfig)) {
                $score++;
            }
        }

        // VSX es exclusivo de Aruba
        if (preg_match('/^vsx\s+/m', $rawConfig)) {
            return true;
        }

        // Interfaz 1/1/1 sin "GigabitEthernet" es característica de AOS-CX
        if (preg_match('/^interface\s+\d+\/\d+\/\d+\b/m', $rawConfig)
            && ! preg_match('/GigabitEthernet|FastEthernet|TenGigabitEthernet/m', $rawConfig)) {
            return true;
        }

        return $score >= 2;
    }

    public function vendorSlug(): string
    {
        return 'aruba-oscx';
    }

    public function parse(string $rawConfig): NetworkDevice
    {
        // TODO Sprint 5: implementación completa del parser AOS-CX.
        $device = new NetworkDevice(detectedVendor: 'aruba-oscx');

        if (preg_match('/^hostname\s+(.+)/m', $rawConfig, $m)) {
            $device->hostname = trim($m[1]);
        }

        return $device;
    }
}
