<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Collection;

/**
 * Fabricante / Sistema Operativo soportado.
 *
 * @property int         $id
 * @property string      $slug
 * @property string      $name
 * @property string|null $os_family
 * @property array|null  $detection_patterns
 * @property bool        $active
 */
class Vendor extends Model
{
    protected $fillable = [
        'slug',
        'name',
        'os_family',
        'detection_patterns',
        'active',
    ];

    protected $casts = [
        'detection_patterns' => 'array',
        'active'             => 'boolean',
    ];

    // ─── Relaciones ───────────────────────────────────────────────

    public function vendorFeatures(): HasMany
    {
        return $this->hasMany(VendorFeature::class);
    }

    public function features(): BelongsToMany
    {
        return $this->belongsToMany(Feature::class, 'vendor_features')
                    ->withPivot(['supported', 'limitations', 'notes'])
                    ->withTimestamps();
    }

    public function commands(): HasMany
    {
        return $this->hasMany(VendorCommand::class);
    }

    /** Equivalencias donde este vendor es el origen */
    public function sourceEquivalences(): HasMany
    {
        return $this->hasMany(FeatureEquivalence::class, 'source_vendor_id');
    }

    /** Equivalencias donde este vendor es el destino */
    public function targetEquivalences(): HasMany
    {
        return $this->hasMany(FeatureEquivalence::class, 'target_vendor_id');
    }

    /** Ejemplos de migración donde este vendor es el origen */
    public function sourceMigrationExamples(): HasMany
    {
        return $this->hasMany(MigrationExample::class, 'source_vendor_id');
    }

    /** Ejemplos de migración donde este vendor es el destino */
    public function targetMigrationExamples(): HasMany
    {
        return $this->hasMany(MigrationExample::class, 'target_vendor_id');
    }

    // ─── Scopes ───────────────────────────────────────────────────

    public function scopeActive($query)
    {
        return $query->where('active', true);
    }

    // ─── Helpers ──────────────────────────────────────────────────

    /**
     * Detecta si una configuración de texto pertenece a este vendor
     * usando los patrones registrados en detection_patterns.
     */
    public function matchesConfig(string $rawConfig): bool
    {
        $patterns = $this->detection_patterns ?? [];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $rawConfig)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Devuelve los comandos activos agrupados por feature slug.
     */
    public function commandsByFeature(): Collection
    {
        return $this->commands()
                    ->where('active', true)
                    ->with('feature')
                    ->get()
                    ->groupBy(fn (VendorCommand $cmd) => $cmd->feature->slug);
    }
}
