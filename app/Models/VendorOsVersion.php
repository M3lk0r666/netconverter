<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Builder;

/**
 * Versión de OS de un fabricante.
 *
 * Permite filtrar reglas y restricciones según la versión específica
 * del equipo origen o la versión destino seleccionada por el usuario.
 *
 * @property int         $id
 * @property int         $vendor_id
 * @property string      $version_string
 * @property int         $version_major
 * @property int         $version_minor
 * @property string|null $version_patch
 * @property string|null $release_date
 * @property string|null $end_of_support
 * @property array|null  $feature_notes
 * @property bool        $is_lts
 * @property bool        $active
 */
class VendorOsVersion extends Model
{
    protected $fillable = [
        'vendor_id',
        'version_string',
        'version_major',
        'version_minor',
        'version_patch',
        'release_date',
        'end_of_support',
        'feature_notes',
        'is_lts',
        'active',
    ];

    protected $casts = [
        'feature_notes'   => 'array',
        'is_lts'          => 'boolean',
        'active'          => 'boolean',
        'release_date'    => 'date',
        'end_of_support'  => 'date',
    ];

    // ─── Relaciones ───────────────────────────────────────────────

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    // ─── Scopes ───────────────────────────────────────────────────

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('active', true);
    }

    public function scopeLts(Builder $query): Builder
    {
        return $query->where('is_lts', true)->where('active', true);
    }

    public function scopeForVendor(Builder $query, int|string $vendorId): Builder
    {
        if (is_string($vendorId)) {
            return $query->whereHas('vendor', fn ($q) => $q->where('slug', $vendorId));
        }
        return $query->where('vendor_id', $vendorId);
    }

    // ─── Helpers ─────────────────────────────────────────────────

    public function isEol(): bool
    {
        return $this->end_of_support !== null
            && $this->end_of_support->isPast();
    }

    /**
     * ¿Esta versión es >= a la versión mínima dada?
     * Compara major.minor numericamente.
     */
    public function isAtLeast(string $minVersion): bool
    {
        [$major, $minor] = $this->parseVersionString($minVersion);

        if ($this->version_major !== $major) {
            return $this->version_major > $major;
        }
        return $this->version_minor >= $minor;
    }

    /**
     * ¿Esta versión es <= a la versión máxima dada?
     */
    public function isAtMost(string $maxVersion): bool
    {
        [$major, $minor] = $this->parseVersionString($maxVersion);

        if ($this->version_major !== $major) {
            return $this->version_major < $major;
        }
        return $this->version_minor <= $minor;
    }

    /** Obtener la última versión LTS de un vendor por slug. */
    public static function latestLtsFor(string $vendorSlug): ?self
    {
        return static::active()
            ->lts()
            ->forVendor($vendorSlug)
            ->orderByDesc('version_major')
            ->orderByDesc('version_minor')
            ->first();
    }

    /** Todas las versiones activas de un vendor, ordenadas desc. */
    public static function allForVendor(string $vendorSlug): \Illuminate\Database\Eloquent\Collection
    {
        return static::active()
            ->forVendor($vendorSlug)
            ->orderByDesc('version_major')
            ->orderByDesc('version_minor')
            ->get();
    }

    private function parseVersionString(string $version): array
    {
        $parts = explode('.', $version);
        return [(int) ($parts[0] ?? 0), (int) ($parts[1] ?? 0)];
    }
}
