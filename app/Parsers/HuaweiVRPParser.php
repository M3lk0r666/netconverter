<?php

declare(strict_types=1);

namespace App\Parsers;

use App\NetworkModel\NetworkDevice;
use App\Parsers\Contracts\ConfigParserInterface;
use App\Parsers\Concerns\ExpandsVlanRanges;

/**
 * Parser para configuraciones Huawei VRP (Versatile Routing Platform).
 *
 * Sprint 5: Implementación completa.
 * Sprint 2: Stub con detección funcional.
 *
 * Patrones VRP característicos:
 *   - sysname <hostname>
 *   - interface GigabitEthernet0/0/0
 *   - vlan batch 10 20 30
 *   - port link-type access|trunk
 *   - ospf <pid>  (sin `router`)
 */
class HuaweiVRPParser implements ConfigParserInterface
{
    use ExpandsVlanRanges;

    public static function detect(string $rawConfig): bool
    {
        $patterns = [
            '/^sysname\s+/m',
            '/^interface\s+GigabitEthernet\d+\/\d+\/\d+/m',
            '/^vlan\s+batch\s+/m',
            '/^port\s+link-type\s+(access|trunk)/m',
            '/^ospf\s+\d+\s*$/m',
            '/^snmp-agent\s+community\s+(read|write)/m',
            '/^user-interface\s+vty/m',
        ];

        $score = 0;
        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $rawConfig)) {
                $score++;
            }
        }

        // sysname es suficientemente único de VRP
        if (preg_match('/^sysname\s+/m', $rawConfig)) {
            return true;
        }

        return $score >= 2;
    }

    public function vendorSlug(): string
    {
        return 'huawei-vrp';
    }

    public function parse(string $rawConfig): NetworkDevice
    {
        // TODO Sprint 5: implementación completa del parser Huawei VRP.
        $device = new NetworkDevice(detectedVendor: 'huawei-vrp');

        // sysname equivale a hostname
        if (preg_match('/^sysname\s+(.+)/m', $rawConfig, $m)) {
            $device->hostname = trim($m[1]);
        }

        return $device;
    }
}
