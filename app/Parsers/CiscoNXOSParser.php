<?php

declare(strict_types=1);

namespace App\Parsers;

use App\NetworkModel\NetworkDevice;
use App\Parsers\Contracts\ConfigParserInterface;
use App\Parsers\Concerns\ExpandsVlanRanges;

/**
 * Parser para configuraciones Cisco NX-OS (Nexus).
 *
 * Sprint 5: Implementación completa.
 * Sprint 2: Stub con detección funcional.
 *
 * NX-OS se detecta ANTES que IOS en ParserFactory porque comparte
 * muchos patrones pero tiene sintaxis específica (feature X, vpc, etc.)
 */
class CiscoNXOSParser implements ConfigParserInterface
{
    use ExpandsVlanRanges;

    public static function detect(string $rawConfig): bool
    {
        $patterns = [
            '/^feature\s+(lacp|vpc|ospf|bgp|stp|interface-vlan)/m',
            '/^vpc\s+domain\s+\d+/m',
            '/^interface\s+Ethernet\d+\/\d+/m',
            '/^spanning-tree\s+mode\s+rapid-pvst/m',
            '/^version\s+\d+\.\d+\(\d+\)/m',    // NX-OS version format: 9.3(7)
        ];

        $score = 0;
        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $rawConfig)) {
                $score++;
            }
        }

        // NX-OS específico: `feature` keyword o `vpc`
        if (preg_match('/^feature\s+/m', $rawConfig) || preg_match('/^vpc\s+domain/m', $rawConfig)) {
            return true;
        }

        return $score >= 2;
    }

    public function vendorSlug(): string
    {
        return 'cisco-nxos';
    }

    public function parse(string $rawConfig): NetworkDevice
    {
        // TODO Sprint 5: implementación completa del parser NX-OS.
        // Por ahora devolvemos un modelo básico con vendor detectado.
        $device = new NetworkDevice(detectedVendor: 'cisco-nxos');

        // Extraer hostname básico
        if (preg_match('/^hostname\s+(.+)/m', $rawConfig, $m)) {
            $device->hostname = trim($m[1]);
        }

        $device->role = 'core'; // NX-OS = tipicamente datacenter/core

        return $device;
    }
}
