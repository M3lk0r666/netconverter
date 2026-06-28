<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GeneratedConfig extends Model
{
    protected $fillable = [
        'name',
        'target_vendor',
        'form_data',
        'result_config',
        'notes',
        'audit_report',
        'audit_text',
        'audited_at',
        'validated',
        'validation_notes',
        'provider_used',
        'model_used',
    ];

    protected $casts = [
        'form_data'    => 'array',
        'audit_report' => 'array',
        'validated'    => 'boolean',
        'audited_at'   => 'datetime',
    ];

    // ── Accessors ────────────────────────────────────────────────

    /** Hostname del switch desde form_data */
    public function getSysnameAttribute(): string
    {
        return $this->form_data['system']['sysname'] ?? '—';
    }

    /** Número de VLANs configuradas */
    public function getVlanCountAttribute(): int
    {
        return count($this->form_data['vlans'] ?? []);
    }

    /** Etiqueta legible del vendor destino */
    public function getTargetVendorLabelAttribute(): string
    {
        return match ($this->target_vendor) {
            'extreme-exos' => 'Extreme EXOS',
            'aruba-oscx'   => 'Aruba OS-CX',
            default        => $this->target_vendor,
        };
    }
}
