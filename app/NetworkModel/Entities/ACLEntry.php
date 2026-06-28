<?php

declare(strict_types=1);

namespace App\NetworkModel\Entities;

/**
 * Entrada individual de una ACL (Access Control List).
 *
 * Representa la INTENCIÓN de filtrado, no la sintaxis del fabricante.
 * Una entrada puede ser:
 *   - permit/deny de un protocolo entre source y destination
 *   - un remark (comentario descriptivo)
 *
 * Ejemplos equivalentes entre fabricantes:
 *   Cisco IOS:  permit tcp 10.0.0.0 0.0.0.255 any eq 443
 *   Huawei VRP: rule 10 permit tcp source 10.0.0.0 0.0.0.255 destination any eq 443
 *   Extreme:    entry E1 { if { protocol tcp; source-address 10.0.0.0/24; ... } then permit; }
 */
class ACLEntry
{
    public function __construct(
        public int     $sequence            = 10,
        public string  $action              = 'permit',    // permit | deny | remark
        public string  $protocol            = 'ip',        // ip | tcp | udp | icmp | ospf | any | ...
        public string  $source              = 'any',       // IP, 'any', 'host X.X.X.X'
        public ?string $sourceWildcard      = null,        // wildcard mask (IOS) o prefix
        public ?string $sourcePort          = null,        // eq 80 | range 1024 65535 | gt 1023
        public string  $destination         = 'any',
        public ?string $destinationWildcard = null,
        public ?string $destinationPort     = null,        // eq 443 | range ...
        public ?string $icmpType            = null,        // echo | echo-reply | unreachable ...
        public ?string $remark              = null,        // texto del remark
        public bool    $log                 = false,       // log al final de la entrada
        public bool    $established         = false,       // flag TCP established
    ) {}

    public function isRemark(): bool
    {
        return $this->action === 'remark';
    }

    // ─── Helpers de legibilidad ───────────────────────────────────

    /**
     * Representación compacta de la entrada (independiente de vendor).
     */
    public function toHumanReadable(): string
    {
        if ($this->isRemark()) {
            return "# {$this->remark}";
        }

        $src = $this->source !== 'any'
            ? ($this->sourceWildcard ? "{$this->source}/{$this->sourceWildcard}" : $this->source)
            : 'any';
        $dst = $this->destination !== 'any'
            ? ($this->destinationWildcard ? "{$this->destination}/{$this->destinationWildcard}" : $this->destination)
            : 'any';

        $parts = [
            "{$this->sequence}:",
            strtoupper($this->action),
            $this->protocol,
            "src={$src}",
        ];
        if ($this->sourcePort)      $parts[] = "sport={$this->sourcePort}";
        $parts[] = "dst={$dst}";
        if ($this->destinationPort) $parts[] = "dport={$this->destinationPort}";
        if ($this->icmpType)        $parts[] = "icmp={$this->icmpType}";
        if ($this->established)     $parts[] = 'established';
        if ($this->log)             $parts[] = 'log';

        return implode(' ', $parts);
    }

    // ─── Serialización ────────────────────────────────────────────

    public function toArray(): array
    {
        return [
            'sequence'             => $this->sequence,
            'action'               => $this->action,
            'protocol'             => $this->protocol,
            'source'               => $this->source,
            'source_wildcard'      => $this->sourceWildcard,
            'source_port'          => $this->sourcePort,
            'destination'          => $this->destination,
            'destination_wildcard' => $this->destinationWildcard,
            'destination_port'     => $this->destinationPort,
            'icmp_type'            => $this->icmpType,
            'remark'               => $this->remark,
            'log'                  => $this->log,
            'established'          => $this->established,
        ];
    }

    public static function fromArray(array $data): self
    {
        return new self(
            sequence:            (int) ($data['sequence']             ?? 10),
            action:              $data['action']               ?? 'permit',
            protocol:            $data['protocol']             ?? 'ip',
            source:              $data['source']               ?? 'any',
            sourceWildcard:      $data['source_wildcard']      ?? null,
            sourcePort:          $data['source_port']          ?? null,
            destination:         $data['destination']          ?? 'any',
            destinationWildcard: $data['destination_wildcard'] ?? null,
            destinationPort:     $data['destination_port']     ?? null,
            icmpType:            $data['icmp_type']            ?? null,
            remark:              $data['remark']               ?? null,
            log:                 (bool) ($data['log']          ?? false),
            established:         (bool) ($data['established']  ?? false),
        );
    }
}
