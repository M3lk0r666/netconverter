<?php

declare(strict_types=1);

namespace App\NetworkModel\Entities;

/**
 * Servicio de gestión/infraestructura configurado en el equipo.
 *
 * Tipos soportados:
 *   snmp    → SNMP v2c/v3 con comunidades y trap receivers
 *   ntp     → Servidores NTP
 *   syslog  → Servidores syslog remotos
 *   radius  → Servidor RADIUS para AAA
 *   tacacs  → Servidor TACACS+ para AAA
 *   ssh     → Configuración SSH
 *   dns     → Servidores DNS
 *   aaa     → Configuración global AAA
 */
class ServiceConfig
{
    public function __construct(
        public string $type,
        /** @var array<string, mixed> */
        public array  $config = [],
    ) {}

    // ─── Factories para tipos comunes ─────────────────────────────

    public static function snmp(
        array  $communities  = [],   // [['name'=>'public','access'=>'RO'], ...]
        array  $trapReceivers= [],   // [['ip'=>'10.0.0.5','community'=>'public'], ...]
        ?string $contact     = null,
        ?string $location    = null,
        string  $version     = 'v2c',
    ): self {
        return new self('snmp', compact('communities', 'trapReceivers', 'contact', 'location', 'version'));
    }

    public static function ntp(
        array  $servers  = [],  // ['10.0.0.1', '10.0.0.2']
        ?string $timezone = null,
        bool   $master   = false,
    ): self {
        return new self('ntp', compact('servers', 'timezone', 'master'));
    }

    public static function syslog(
        array  $hosts    = [],  // ['10.0.0.5', ...]
        string $level    = 'informational',
        ?string $facility = null,
    ): self {
        return new self('syslog', compact('hosts', 'level', 'facility'));
    }

    public static function radius(
        array  $servers     = [],  // [['ip'=>'...', 'port'=>1812, 'key'=>'...'], ...]
        bool   $enabled     = true,
        string $authOrder   = 'radius local',
    ): self {
        return new self('radius', compact('servers', 'enabled', 'authOrder'));
    }

    public static function tacacs(
        array  $servers     = [],  // [['ip'=>'...', 'port'=>49, 'key'=>'...'], ...]
        bool   $enabled     = true,
    ): self {
        return new self('tacacs', compact('servers', 'enabled'));
    }

    public static function ssh(
        int    $version       = 2,
        ?int   $timeout       = null,
        ?int   $retries       = null,
        bool   $enabled       = true,
    ): self {
        return new self('ssh', compact('version', 'timeout', 'retries', 'enabled'));
    }

    // ─── Serialización ────────────────────────────────────────────

    public function toArray(): array
    {
        return [
            'type'   => $this->type,
            'config' => $this->config,
        ];
    }

    public static function fromArray(array $data): self
    {
        return new self(
            type:   $data['type'],
            config: $data['config'] ?? [],
        );
    }
}
