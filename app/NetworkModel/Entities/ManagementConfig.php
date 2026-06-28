<?php

declare(strict_types=1);

namespace App\NetworkModel\Entities;

/**
 * Configuración de gestión del equipo.
 * Hostname, dominio, DNS, banner y usuarios locales.
 */
class ManagementConfig
{
    public function __construct(
        public string  $hostname       = '',
        public ?string $domainName     = null,
        /** @var string[] */
        public array   $dnsServers     = [],
        public ?string $banner         = null,
        public ?string $enablePassword = null,
        public bool    $passwordEncrypt = false,
        /** @var array<string, string> username → privilege level */
        public array   $localUsers     = [],
        /** @var array<string, mixed> */
        public array   $vtyConfig      = [],
    ) {}

    public function toArray(): array
    {
        return [
            'hostname'         => $this->hostname,
            'domain_name'      => $this->domainName,
            'dns_servers'      => $this->dnsServers,
            'banner'           => $this->banner,
            'enable_password'  => $this->enablePassword ? '***' : null,
            'password_encrypt' => $this->passwordEncrypt,
            'local_users'      => $this->localUsers,
            'vty_config'       => $this->vtyConfig,
        ];
    }

    public static function fromArray(array $data): self
    {
        return new self(
            hostname:       $data['hostname']         ?? '',
            domainName:     $data['domain_name']      ?? null,
            dnsServers:     $data['dns_servers']      ?? [],
            banner:         $data['banner']           ?? null,
            enablePassword: null,   // nunca se deserializa por seguridad
            passwordEncrypt:  (bool) ($data['password_encrypt'] ?? false),
            localUsers:     $data['local_users']      ?? [],
            vtyConfig:      $data['vty_config']       ?? [],
        );
    }
}
