<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Funcionalidad de red (vendor-agnostic).
 * Representa una INTENCIÓN, nunca una sintaxis de fabricante.
 *
 * @property int    $id
 * @property string $slug        Ej: 'vlan', 'lacp', 'stp-mstp'
 * @property string $name        Ej: 'VLANs', 'LACP / Link Aggregation'
 * @property string $category    l2 | l3 | security | management | qos
 * @property string $description
 * @property bool   $active
 */
class Feature extends Model
{
    protected $fillable = [
        'slug',
        'name',
        'category',
        'description',
        'active',
    ];

    protected $casts = [
        'active' => 'boolean',
    ];

    // ─── Relaciones ───────────────────────────────────────────────

    public function vendorFeatures(): HasMany
    {
        return $this->hasMany(VendorFeature::class);
    }

    public function vendors(): BelongsToMany
    {
        return $this->belongsToMany(Vendor::class, 'vendor_features')
                    ->withPivot(['supported', 'limitations', 'notes'])
                    ->withTimestamps();
    }

    public function commands(): HasMany
    {
        return $this->hasMany(VendorCommand::class);
    }

    public function equivalences(): HasMany
    {
        return $this->hasMany(FeatureEquivalence::class);
    }

    // ─── Scopes ───────────────────────────────────────────────────

    public function scopeActive($query)
    {
        return $query->where('active', true);
    }

    public function scopeByCategory($query, string $category)
    {
        return $query->where('category', $category);
    }

    // ─── Helpers ──────────────────────────────────────────────────

    /**
     * Devuelve las categorías disponibles con sus etiquetas.
     */
    public static function categories(): array
    {
        return [
            'l2'         => 'Capa 2',
            'l3'         => 'Capa 3 / Routing',
            'security'   => 'Seguridad',
            'management' => 'Gestión',
            'qos'        => 'QoS',
        ];
    }
}
