<?php

declare(strict_types=1);

namespace App\Parsers;

use App\NetworkModel\NetworkDevice;
use App\Parsers\Contracts\ConfigParserInterface;
use App\Parsers\Concerns\ExpandsVlanRanges;

/**
 * Parser para configuraciones Extreme EXOS.
 *
 * Sprint 5: Implementación completa.
 * Sprint 2: Stub con detección funcional.
 *
 * EXOS no usa bloques indentados sino comandos planos:
 *   configure vlan Users add ports 1-24 untagged
 *   configure ospf routerid 1.1.1.1
 *   enable ospf
 */
class ExtremeEXOSParser implements ConfigParserInterface
{
    use ExpandsVlanRanges;

    public static function detect(string $rawConfig): bool
    {
        $patterns = [
            '/^configure\s+vlan\s+\S+\s+add\s+ports/m',
            '/^create\s+vlan\s+/m',
            '/^configure\s+stpd\s+/m',
            '/^enable\s+ospf\b/m',
            '/^configure\s+ospf\s+/m',
            '/^create\s+lacp\s+/m',
            '/^configure\s+snmp\s+/m',
        ];

        $score = 0;
        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $rawConfig)) {
                $score++;
            }
        }

        // `create vlan` es muy característico de EXOS
        if (preg_match('/^create\s+vlan\s+/m', $rawConfig)) {
            return true;
        }

        return $score >= 2;
    }

    public function vendorSlug(): string
    {
        return 'extreme-exos';
    }

    public function parse(string $rawConfig): NetworkDevice
    {
        // TODO Sprint 5: implementación completa del parser EXOS.
        $device = new NetworkDevice(detectedVendor: 'extreme-exos');

        // configure sys-name o set system name
        if (preg_match('/^configure\s+sys(?:tem)?[-\s]name\s+(.+)/m', $rawConfig, $m)) {
            $device->hostname = trim($m[1]);
        }

        return $device;
    }
}
