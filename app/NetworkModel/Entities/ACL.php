<?php

declare(strict_types=1);

namespace App\NetworkModel\Entities;

/**
 * Access Control List — representación neutral de un filtro de tráfico.
 *
 * Tipos:
 *   standard  → filtra solo por source IP (Cisco standard ACL numbered 1-99, 1300-1999)
 *   extended  → filtra por src, dst, protocolo, puerto (Cisco extended, Huawei avanzado)
 *   named     → ACL nombrada (IOS: ip access-list extended NAME)
 *
 * Las ACLs se aplican en interfaces via:
 *   NetworkInterface::$ingressAcl  (inbound)
 *   NetworkInterface::$egressAcl   (outbound)
 */
class ACL
{
    /** @var ACLEntry[] */
    public array $entries = [];

    public function __construct(
        public string  $name,
        public string  $type     = 'extended',  // standard | extended | named
        public ?string $remark   = null,         // descripción global de la ACL
    ) {}

    // ─── Helpers ─────────────────────────────────────────────────

    /** Número de entradas activas (excluye remarks). */
    public function activeEntryCount(): int
    {
        return count(array_filter($this->entries, fn (ACLEntry $e) => ! $e->isRemark()));
    }

    /** ¿La ACL tiene al menos un deny explícito (además del implícito)? */
    public function hasExplicitDeny(): bool
    {
        foreach ($this->entries as $entry) {
            if ($entry->action === 'deny') return true;
        }
        return false;
    }

    /** ¿Termina con deny any? (best practice de auditoría). */
    public function hasImplicitDenyAny(): bool
    {
        $actives = array_filter($this->entries, fn (ACLEntry $e) => ! $e->isRemark());
        if (empty($actives)) return false;

        $last = end($actives);
        return $last->action === 'deny'
            && $last->source      === 'any'
            && $last->destination === 'any';
    }

    // ─── Serialización ────────────────────────────────────────────

    public function toArray(): array
    {
        return [
            'name'    => $this->name,
            'type'    => $this->type,
            'remark'  => $this->remark,
            'entries' => array_map(fn (ACLEntry $e) => $e->toArray(), $this->entries),
        ];
    }

    public static function fromArray(array $data): self
    {
        $acl = new self(
            name:   $data['name'],
            type:   $data['type']   ?? 'extended',
            remark: $data['remark'] ?? null,
        );

        $acl->entries = array_map(
            fn (array $e) => ACLEntry::fromArray($e),
            $data['entries'] ?? []
        );

        return $acl;
    }
}
