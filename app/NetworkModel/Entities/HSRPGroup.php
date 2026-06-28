<?php

declare(strict_types=1);

namespace App\NetworkModel\Entities;

/**
 * Grupo HSRP o VRRP en una interfaz.
 * Ambos protocolos representan la misma intención funcional:
 * redundancia de gateway. Se mapean a VRRP en EXOS.
 */
class HSRPGroup
{
    public function __construct(
        public int     $groupId,
        public string  $virtualIp,
        public string  $protocol    = 'hsrp',   // 'hsrp' | 'vrrp'
        public int     $priority    = 100,
        public bool    $preempt     = false,
        public ?int    $helloTimer  = null,
        public ?int    $holdTimer   = null,
        public ?string $trackObject = null,
    ) {}

    public function toArray(): array
    {
        return [
            'group_id'     => $this->groupId,
            'virtual_ip'   => $this->virtualIp,
            'protocol'     => $this->protocol,
            'priority'     => $this->priority,
            'preempt'      => $this->preempt,
            'hello_timer'  => $this->helloTimer,
            'hold_timer'   => $this->holdTimer,
            'track_object' => $this->trackObject,
        ];
    }

    public static function fromArray(array $data): self
    {
        return new self(
            groupId:     (int) $data['group_id'],
            virtualIp:   $data['virtual_ip'],
            protocol:    $data['protocol']     ?? 'hsrp',
            priority:    (int) ($data['priority']  ?? 100),
            preempt:     (bool) ($data['preempt']   ?? false),
            helloTimer:  isset($data['hello_timer'])  ? (int) $data['hello_timer']  : null,
            holdTimer:   isset($data['hold_timer'])   ? (int) $data['hold_timer']   : null,
            trackObject: $data['track_object'] ?? null,
        );
    }
}
