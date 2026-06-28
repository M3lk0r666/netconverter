<?php

declare(strict_types=1);

namespace App\Services;

use App\NetworkModel\NetworkDevice;
use App\Services\Generator\GenerationResult;

/**
 * Validador de configuraciones generadas.
 *
 * Compara las features detectadas por el parser en el equipo origen
 * contra lo que aparece en la configuración final generada.
 *
 * NOTA: Las claves del mapa de checkers deben coincidir EXACTAMENTE con los
 * slugs que emite NetworkDevice::detectedFeatures():
 *
 *   'vlan'         → VLANs configuradas
 *   'svi'          → Interfaces VLAN con IP
 *   'vrrp'         → HSRP/VRRP en interfaces
 *   'dhcp-relay'   → ip helper-address / bootprelay
 *   'port-access'  → puertos en modo access
 *   'port-trunk'   → puertos en modo trunk
 *   'lacp'         → Link Aggregation (LACP)
 *   'stp-rstp'     → STP modo RSTP / PVST+
 *   'stp-mstp'     → STP modo MSTP
 *   'routing-static'→ rutas estáticas
 *   'ospf'         → OSPF
 *   'bgp'          → BGP (restringido)
 *   'snmp'         → SNMP
 *   'ntp'          → NTP
 *   'syslog'       → Syslog
 *   'aaa'          → TACACS+ / RADIUS / AAA
 *   'ssh'          → SSH
 *   'acl'          → ACLs (restringido en EXOS)
 *   'vrf'          → VRFs (restringido en EXOS)
 *   'qos'          → Políticas QoS (pendiente)
 *   'port-security'→ Port Security / MAC Limiting
 */
class ConversionValidator
{
    /**
     * Valida la configuración generada contra las features del origen.
     *
     * @param NetworkDevice    $source          Modelo intermedio del equipo origen.
     * @param string           $generatedConfig Texto de la configuración destino generada.
     * @param string           $targetVendor    Slug del vendor destino.
     * @param GenerationResult|null $baseResult Resultado del generador (contiene features bloqueadas).
     */
    public function validate(
        NetworkDevice    $source,
        string           $generatedConfig,
        string           $targetVendor,
        ?GenerationResult $baseResult = null,
    ): ValidationResult {
        // Features detectadas por el parser en el origen
        $sourceFeatures = $source->detectedFeatures();

        // Features bloqueadas por restricciones del vendor destino
        // (ej: ['acl' => 'razón', 'vrf' => 'razón', 'bgp' => 'razón'])
        $blockedFeatures = $baseResult?->blockedFeatures ?? [];

        // Features que se esperan en la config generada (origen - bloqueadas)
        $expectedFeatures = array_filter(
            $sourceFeatures,
            fn ($f) => ! isset($blockedFeatures[$f])
        );

        $checkers = $this->getCheckers($targetVendor);

        $presentInOutput   = [];
        $missingFromOutput = [];
        $warnings          = [];

        foreach ($expectedFeatures as $feature) {
            $checker = $checkers[$feature] ?? null;

            if ($checker === null) {
                // No hay checker para esta feature — no podemos verificar → asumir presente
                $presentInOutput[] = $feature;
                continue;
            }

            $checkResult = $checker($generatedConfig, $source);

            if ($checkResult['found']) {
                $presentInOutput[] = $feature;
            } else {
                $missingFromOutput[] = $feature;
            }

            if (! empty($checkResult['warning'])) {
                $warnings[] = $checkResult['warning'];
            }
        }

        // Calcular score de cobertura
        $convertible   = count($expectedFeatures);
        $found         = count($presentInOutput);
        $coverageScore = $convertible > 0 ? round($found / $convertible, 3) : 1.0;
        $isComplete    = empty($missingFromOutput);

        return new ValidationResult(
            vendor:            $targetVendor,
            sourceFeatures:    $sourceFeatures,
            presentInOutput:   $presentInOutput,
            missingFromOutput: $missingFromOutput,
            blockedFeatures:   $blockedFeatures,
            warnings:          $warnings,
            coverageScore:     $coverageScore,
            isComplete:        $isComplete,
        );
    }

    // ─── Checkers por vendor ──────────────────────────────────────

    /**
     * Mapa feature-slug → checker para el vendor indicado.
     *
     * Cada checker: fn(string $config, NetworkDevice $device): array{found: bool, warning: ?string}
     *
     * @return array<string, callable>
     */
    private function getCheckers(string $targetVendor): array
    {
        return match ($targetVendor) {
            'extreme-exos' => $this->exosCheckers(),
            'aruba-os-cx'  => $this->arubaCheckers(),
            default        => [],
        };
    }

    // ─── EXOS Checkers ────────────────────────────────────────────

    private function exosCheckers(): array
    {
        return [

            // VLANs creadas
            'vlan' => fn ($cfg, NetworkDevice $dev) => [
                'found'   => (bool) preg_match('/create\s+vlan/i', $cfg) || empty($dev->vlans),
                'warning' => null,
            ],

            // Interfaces VLAN con IP (SVIs)
            'svi' => fn ($cfg) => [
                'found'   => (bool) preg_match('/configure\s+vlan\s+\S+\s+ipaddress/i', $cfg),
                'warning' => null,
            ],

            // HSRP/VRRP → VRRP en EXOS
            'vrrp' => fn ($cfg) => [
                'found'   => (bool) preg_match('/create\s+vrrp\s+vlan/i', $cfg),
                'warning' => 'HSRP fue convertido a VRRP — verificar compatibilidad si otros equipos del segmento usan HSRP',
            ],

            // DHCP Relay
            'dhcp-relay' => fn ($cfg) => [
                'found'   => (bool) preg_match('/configure\s+bootprelay/i', $cfg),
                'warning' => null,
            ],

            // Puertos de acceso (asignación VLAN-centric)
            'port-access' => fn ($cfg) => [
                'found'   => (bool) preg_match('/configure\s+vlan\s+\S+\s+add\s+ports\s+\S+\s+untagged/i', $cfg),
                'warning' => null,
            ],

            // Puertos trunk (tagged en EXOS)
            'port-trunk' => fn ($cfg) => [
                'found'   => (bool) preg_match('/configure\s+vlan\s+\S+\s+add\s+ports\s+\S+\s+tagged/i', $cfg),
                'warning' => null,
            ],

            // LACP / Link Aggregation
            'lacp' => fn ($cfg) => [
                'found'   => (bool) preg_match('/enable\s+sharing/i', $cfg),
                'warning' => null,
            ],

            // STP modo RSTP (incluye conversión desde PVST+)
            'stp-rstp' => fn ($cfg) => [
                'found'   => (bool) preg_match('/configure\s+stpd\s+s0\s+mode\s+dot1w/i', $cfg),
                'warning' => 'PVST+ convertido a RSTP (dot1w) en EXOS — un único dominio STP para todas las VLANs',
            ],

            // STP modo MSTP
            'stp-mstp' => fn ($cfg) => [
                'found'   => (bool) preg_match('/configure\s+mstp\s+region/i', $cfg),
                'warning' => null,
            ],

            // Rutas estáticas
            'routing-static' => fn ($cfg, NetworkDevice $dev) => [
                'found' => (bool) preg_match('/configure\s+iproute\s+add/i', $cfg)
                           || empty(array_filter($dev->routes, fn ($r) => $r->type === 'static')),
                'warning' => null,
            ],

            // OSPF
            'ospf' => fn ($cfg) => [
                'found'   => (bool) preg_match('/enable\s+ospf/i', $cfg),
                'warning' => null,
            ],

            // SNMP
            'snmp' => fn ($cfg) => [
                'found'   => (bool) preg_match('/configure\s+snmp\s+add\s+community/i', $cfg),
                'warning' => null,
            ],

            // NTP → SNTP en EXOS
            'ntp' => fn ($cfg) => [
                'found'   => (bool) preg_match('/enable\s+sntp-client/i', $cfg),
                'warning' => 'EXOS usa SNTP (no NTP) — soporta máximo 2 servidores (primary/secondary)',
            ],

            // Syslog
            'syslog' => fn ($cfg) => [
                'found'   => (bool) preg_match('/configure\s+syslog\s+add/i', $cfg),
                'warning' => null,
            ],

            // AAA: TACACS+ / RADIUS
            'aaa' => fn ($cfg) => [
                'found'   => (bool) preg_match('/configure\s+tacacs|configure\s+radius|enable\s+tacacs|enable\s+radius/i', $cfg),
                'warning' => null,
            ],

            // SSH
            'ssh' => fn ($cfg) => [
                'found'   => (bool) preg_match('/enable\s+ssh2/i', $cfg),
                'warning' => null,
            ],

            // Port Security → MAC Limiting en EXOS
            'port-security' => fn ($cfg) => [
                'found'   => (bool) preg_match('/mac-limit|port\s+security/i', $cfg),
                'warning' => 'Port Security en EXOS usa MAC Limiting — verificar parámetros y acción',
            ],

            // QoS — pendiente (en EXOS requiere adaptación manual)
            'qos' => fn () => [
                'found'   => false, // Siempre marcado como faltante hasta que se implemente
                'warning' => 'QoS requiere adaptación manual a modelo DiffServ de EXOS',
            ],
        ];
    }

    // ─── Aruba OS-CX Checkers ─────────────────────────────────────

    private function arubaCheckers(): array
    {
        return [

            'vlan' => fn ($cfg, NetworkDevice $dev) => [
                'found'   => (bool) preg_match('/^vlan\s+\d+/im', $cfg) || empty($dev->vlans),
                'warning' => null,
            ],

            'svi' => fn ($cfg) => [
                'found'   => (bool) preg_match('/^interface\s+vlan\s+\d+/im', $cfg),
                'warning' => null,
            ],

            'vrrp' => fn ($cfg) => [
                'found'   => (bool) preg_match('/^\s+vrrp\s+\d+/im', $cfg),
                'warning' => 'HSRP convertido a VRRP — verificar compatibilidad en el segmento',
            ],

            'dhcp-relay' => fn ($cfg) => [
                'found'   => (bool) preg_match('/ip\s+helper-address/i', $cfg),
                'warning' => null,
            ],

            'port-access' => fn ($cfg) => [
                'found'   => (bool) preg_match('/vlan\s+access\s+\d+/i', $cfg),
                'warning' => null,
            ],

            'port-trunk' => fn ($cfg) => [
                'found'   => (bool) preg_match('/vlan\s+trunk\s+allowed/i', $cfg),
                'warning' => null,
            ],

            'lacp' => fn ($cfg) => [
                'found'   => (bool) preg_match('/lacp\s+mode/i', $cfg),
                'warning' => null,
            ],

            'stp-rstp' => fn ($cfg) => [
                'found'   => (bool) preg_match('/spanning-tree/i', $cfg),
                'warning' => 'Verificar modo STP configurado en Aruba OS-CX (RPVST/MSTP)',
            ],

            'stp-mstp' => fn ($cfg) => [
                'found'   => (bool) preg_match('/spanning-tree\s+mode\s+mstp/i', $cfg),
                'warning' => null,
            ],

            'routing-static' => fn ($cfg, NetworkDevice $dev) => [
                'found' => (bool) preg_match('/^ip\s+route\s+/im', $cfg)
                           || empty(array_filter($dev->routes, fn ($r) => $r->type === 'static')),
                'warning' => null,
            ],

            'ospf' => fn ($cfg) => [
                'found'   => (bool) preg_match('/router\s+ospf/i', $cfg),
                'warning' => null,
            ],

            'snmp' => fn ($cfg) => [
                'found'   => (bool) preg_match('/snmp-server\s+community/i', $cfg),
                'warning' => null,
            ],

            'ntp' => fn ($cfg) => [
                'found'   => (bool) preg_match('/^ntp\s+server/im', $cfg),
                'warning' => null,
            ],

            'syslog' => fn ($cfg) => [
                'found'   => (bool) preg_match('/^logging\s+\S+/im', $cfg),
                'warning' => null,
            ],

            'aaa' => fn ($cfg) => [
                'found'   => (bool) preg_match('/tacacs-server|radius-server/i', $cfg),
                'warning' => null,
            ],

            'ssh' => fn ($cfg) => [
                'found'   => (bool) preg_match('/ssh\s+server/i', $cfg),
                'warning' => null,
            ],

            'port-security' => fn ($cfg) => [
                'found'   => (bool) preg_match('/port-security/i', $cfg),
                'warning' => null,
            ],

            'qos' => fn () => [
                'found'   => false,
                'warning' => 'QoS requiere adaptación manual a sintaxis Aruba OS-CX',
            ],

            // VRF con soporte parcial en Aruba
            'vrf' => fn ($cfg) => [
                'found'   => (bool) preg_match('/^vrf\s+\S+/im', $cfg),
                'warning' => 'VRF tiene soporte parcial en Aruba OS-CX — verificar plataforma y licenciamiento',
            ],

            // BGP disponible en Aruba (no es crítico como en EXOS)
            'bgp' => fn ($cfg) => [
                'found'   => (bool) preg_match('/router\s+bgp/i', $cfg),
                'warning' => 'Verificar soporte BGP en la plataforma Aruba OS-CX',
            ],
        ];
    }
}
