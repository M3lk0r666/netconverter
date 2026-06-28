<?php

declare(strict_types=1);

namespace App\Parsers\Concerns;

/**
 * Trait con utilidades para expandir notación de VLANs.
 * Reutilizable en cualquier parser que procese listas de VLANs.
 *
 * Formatos soportados:
 *   "100"             → [100]
 *   "100,200,300"     → [100, 200, 300]
 *   "100-200"         → [100, 101, ..., 200]
 *   "100,200-210,300" → [100, 200, 201, ..., 210, 300]
 *   "all"             → [] (vacío = todas, se interpreta en el generador)
 *   "none"            → []
 */
trait ExpandsVlanRanges
{
    /**
     * Expande una cadena de VLANs a un array de enteros únicos y ordenados.
     *
     * @return int[]
     */
    protected function expandVlanList(string $vlanStr): array
    {
        $vlanStr = trim($vlanStr);

        if (in_array(strtolower($vlanStr), ['all', 'none', ''], true)) {
            return [];
        }

        $vlans = [];

        foreach (explode(',', $vlanStr) as $part) {
            $part = trim($part);

            if ($part === '') continue;

            if (str_contains($part, '-')) {
                [$start, $end] = array_map('intval', explode('-', $part, 2));
                if ($start <= $end) {
                    for ($i = $start; $i <= $end; $i++) {
                        $vlans[] = $i;
                    }
                }
            } else {
                $v = (int) $part;
                if ($v > 0 && $v < 4095) {
                    $vlans[] = $v;
                }
            }
        }

        $unique = array_unique($vlans);
        sort($unique);

        return $unique;
    }

    /**
     * Normaliza el nombre completo de una interfaz IOS.
     * Convierte abreviaturas a nombre completo.
     */
    protected function normalizeInterfaceName(string $name): string
    {
        $name = trim($name);

        // Mapa de prefijos abreviados → completos
        $prefixes = [
            'GigabitEthernet'     => ['Gi', 'gi', 'GE'],
            'FastEthernet'         => ['Fa', 'fa', 'FE'],
            'TenGigabitEthernet'   => ['Te', 'te', 'TenGig'],
            'TwentyFiveGigE'       => ['Twe', 'TF'],
            'FortyGigabitEthernet' => ['Fo', 'Forty'],
            'HundredGigE'          => ['Hu', 'Hun', 'Hund'],
            'Port-channel'         => ['Po', 'po', 'port-channel'],
            'Loopback'             => ['Lo', 'loop'],
            'Tunnel'               => ['Tu', 'tun'],
            'Vlan'                 => ['vl', 'VLAN'],
        ];

        foreach ($prefixes as $full => $shorts) {
            foreach ($shorts as $short) {
                if (str_starts_with($name, $short) && ! str_starts_with($name, $full)) {
                    $suffix = substr($name, strlen($short));
                    // Solo normalizar si el sufijo empieza con dígito (no es otra palabra)
                    if ($suffix !== '' && (ctype_digit($suffix[0]) || $suffix[0] === '/')) {
                        return $full . $suffix;
                    }
                }
            }
        }

        return $name;
    }

    /**
     * Convierte máscara de subred a prefijo CIDR.
     * "255.255.255.0" → 24
     */
    protected function maskToPrefix(string $mask): int
    {
        $prefix = 0;
        foreach (explode('.', $mask) as $octet) {
            $prefix += substr_count(decbin((int) $octet), '1');
        }
        return $prefix;
    }

    /**
     * Convierte wildcard a máscara normal.
     * "0.0.0.255" → "255.255.255.0"
     */
    protected function wildcardToMask(string $wildcard): string
    {
        return implode('.', array_map(
            fn (string $o) => (string) (255 - (int) $o),
            explode('.', $wildcard)
        ));
    }
}
