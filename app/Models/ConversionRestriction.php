<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Builder;

/**
 * Restricción o limitación conocida en una conversión entre fabricantes.
 *
 * Documenta los casos donde la conversión NO es directa:
 * features sin equivalente, pérdida de funcionalidad,
 * diferencias de licencia, workarounds necesarios.
 *
 * @property int         $id
 * @property int|null    $feature_id
 * @property int         $source_vendor_id
 * @property int         $target_vendor_id
 * @property string      $restriction_type
 * @property string      $title
 * @property string      $description
 * @property string|null $workaround
 * @property string      $severity
 * @property string|null $min_resolved_version
 * @property string|null $affects_source_version
 * @property bool        $active
 */
class ConversionRestriction extends Model
{
    protected $fillable = [
        'feature_id',
        'source_vendor_id',
        'target_vendor_id',
        'restriction_type',
        'title',
        'description',
        'workaround',
        'severity',
        'min_resolved_version',
        'affects_source_version',
        'active',
    ];

    protected $casts = [
        'active' => 'boolean',
    ];

    // ─── Constantes ───────────────────────────────────────────────

    const TYPE_UNSUPPORTED         = 'unsupported';
    const TYPE_PARTIAL             = 'partial';
    const TYPE_SYNTAX_DIFF         = 'syntax_diff';
    const TYPE_REQUIRES_WORKAROUND = 'requires_workaround';
    const TYPE_DEPRECATED          = 'deprecated';
    const TYPE_LICENSE_REQUIRED    = 'license_required';

    const SEVERITY_CRITICAL = 'critical';
    const SEVERITY_WARNING  = 'warning';
    const SEVERITY_INFO     = 'info';

    // ─── Relaciones ───────────────────────────────────────────────

    public function feature(): BelongsTo
    {
        return $this->belongsTo(Feature::class);
    }

    public function sourceVendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class, 'source_vendor_id');
    }

    public function targetVendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class, 'target_vendor_id');
    }

    // ─── Scopes ───────────────────────────────────────────────────

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('active', true);
    }

    public function scopeForPair(Builder $query, int $sourceId, int $targetId): Builder
    {
        return $query->where('source_vendor_id', $sourceId)
                     ->where('target_vendor_id', $targetId);
    }

    public function scopeForFeatures(Builder $query, array $featureIds): Builder
    {
        return $query->where(function (Builder $q) use ($featureIds): void {
            if (! empty($featureIds)) {
                $q->whereIn('feature_id', $featureIds)
                  ->orWhereNull('feature_id');
            } else {
                $q->whereNull('feature_id');
            }
        });
    }

    public function scopeCritical(Builder $query): Builder
    {
        return $query->where('severity', self::SEVERITY_CRITICAL);
    }

    public function scopeBySeverity(Builder $query): Builder
    {
        // critical primero, luego warning, luego info
        return $query->orderByRaw("FIELD(severity, 'critical', 'warning', 'info')");
    }

    // ─── Helpers ─────────────────────────────────────────────────

    public function isCritical(): bool
    {
        return $this->severity === self::SEVERITY_CRITICAL;
    }

    public function isResolved(?string $targetVersion = null): bool
    {
        if ($this->min_resolved_version === null) return false;
        if ($targetVersion === null) return false;

        // Comparación simple major.minor
        [$rMaj, $rMin] = array_map('intval', explode('.', $this->min_resolved_version . '.0'));
        [$tMaj, $tMin] = array_map('intval', explode('.', $targetVersion . '.0'));

        return $tMaj > $rMaj || ($tMaj === $rMaj && $tMin >= $rMin);
    }

    public function severityEmoji(): string
    {
        return match ($this->severity) {
            self::SEVERITY_CRITICAL => '🔴',
            self::SEVERITY_WARNING  => '⚠️',
            default                 => 'ℹ️',
        };
    }

    // ─── Consultas de negocio ─────────────────────────────────────

    /**
     * Restricciones para un par de vendors y features detectadas.
     * Listas para inyectar en el prompt.
     */
    public static function forPrompt(
        string $sourceSlug,
        string $targetSlug,
        array  $featureSlugs = [],
        ?string $targetVersion = null
    ): \Illuminate\Database\Eloquent\Collection {
        $sourceVendor = Vendor::where('slug', $sourceSlug)->first();
        $targetVendor = Vendor::where('slug', $targetSlug)->first();

        if (! $sourceVendor || ! $targetVendor) {
            return collect();
        }

        $featureIds = Feature::whereIn('slug', $featureSlugs)->pluck('id')->toArray();

        $restrictions = static::active()
            ->forPair($sourceVendor->id, $targetVendor->id)
            ->forFeatures($featureIds)
            ->with(['feature:id,slug,name'])
            ->bySeverity()
            ->get();

        // Filtrar las que ya están resueltas en la versión destino
        if ($targetVersion) {
            $restrictions = $restrictions->filter(
                fn (self $r) => ! $r->isResolved($targetVersion)
            );
        }

        return $restrictions;
    }
}
