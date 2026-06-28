<?php

namespace App\Models;

use App\Enums\VendorSlug;
use Illuminate\Database\Eloquent\Model;

class Conversion extends Model
{
    protected $fillable = [
        'vendor',
        'vendor_slug',
        'role',
        'source_config',
        'result_config',
        'intermediate_model',
        'features_detected',
        'notes',
        'provider_used',
        'model_used',
        'validated',
        'validation_notes',
        'audit_report',
        'audit_text',
        'audited_at',
    ];

    protected $casts = [
        'validated'          => 'boolean',
        'intermediate_model' => 'array',
        'features_detected'  => 'array',
        'audit_report'       => 'array',
        'audited_at'         => 'datetime',
        // Las configs de red se almacenan cifradas (AES-256-CBC via APP_KEY).
        // Si ya existen registros en texto plano, ejecutar:
        //   php artisan netconverter:encrypt-configs
        'source_config'      => 'encrypted',
        'result_config'      => 'encrypted',
    ];

    /**
     * Conversiones validadas usables como ejemplos RAG.
     */
    public static function getValidatedExamplesFor(string $vendor, string $role, int $limit = 2): \Illuminate\Database\Eloquent\Collection
    {
        return static::where('vendor', $vendor)
            ->where('role', $role)
            ->where('validated', true)
            ->latest()
            ->limit($limit)
            ->get();
    }

    /**
     * Etiqueta legible del fabricante origen.
     * Usa VendorSlug como fuente de verdad para los labels.
     */
    public function getVendorLabelAttribute(): string
    {
        return VendorSlug::tryFrom($this->vendor)?->label() ?? $this->vendor;
    }

    /**
     * Etiqueta legible del rol del equipo.
     */
    public function getRoleLabelAttribute(): string
    {
        return match ($this->role) {
            'access'         => 'Acceso',
            'core'           => 'Core',
            'distribution'   => 'Distribución',
            'stack'          => 'Stack de acceso',
            'collapsed-core' => 'Core colapsado',
            default          => $this->role,
        };
    }
}
