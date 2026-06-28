<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Builder;

/**
 * Equivalencia funcional de una feature entre dos vendors.
 *
 * @property int         $id
 * @property int         $feature_id
 * @property int         $source_vendor_id
 * @property int         $target_vendor_id
 * @property string      $mapping_type     direct | adapted | manual | unsupported
 * @property string|null $conversion_notes
 * @property string|null $limitations
 * @property bool        $active
 */
class FeatureEquivalence extends Model
{
    protected $fillable = [
        'feature_id',
        'source_vendor_id',
        'target_vendor_id',
        'mapping_type',
        'conversion_notes',
        'limitations',
        'active',
    ];

    protected $casts = [
        'active' => 'boolean',
    ];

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

    // ─── Helpers ──────────────────────────────────────────────────

    /**
     * Devuelve las equivalencias de un par source→target como array
     * indexado por feature slug, listo para incluir en el prompt.
     *
     * @return array<string, array{mapping_type: string, notes: string|null, limitations: string|null}>
     */
    public static function forPrompt(string $sourceSlug, string $targetSlug): array
    {
        $sourceId = Vendor::where('slug', $sourceSlug)->value('id');
        $targetId = Vendor::where('slug', $targetSlug)->value('id');

        if (! $sourceId || ! $targetId) {
            return [];
        }

        return static::query()
            ->active()
            ->forPair($sourceId, $targetId)
            ->with('feature:id,slug,name')
            ->get()
            ->keyBy(fn (self $eq) => $eq->feature->slug)
            ->map(fn (self $eq) => [
                'mapping_type' => $eq->mapping_type,
                'notes'        => $eq->conversion_notes,
                'limitations'  => $eq->limitations,
            ])
            ->all();
    }

    /**
     * Verifica si una feature tiene soporte en el vendor destino.
     */
    public static function isSupported(string $featureSlug, string $targetSlug): bool
    {
        $targetId = Vendor::where('slug', $targetSlug)->value('id');

        return static::query()
            ->active()
            ->where('target_vendor_id', $targetId)
            ->whereHas('feature', fn (Builder $q) => $q->where('slug', $featureSlug))
            ->where('mapping_type', '!=', 'unsupported')
            ->exists();
    }
}
