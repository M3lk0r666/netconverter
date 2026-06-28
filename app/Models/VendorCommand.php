<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Builder;

/**
 * Sintaxis exacta de un comando para un vendor y feature específicos.
 * Reemplaza CommandEntry con modelo normalizado y tipado.
 *
 * @property int         $id
 * @property int         $vendor_id
 * @property int         $feature_id
 * @property string      $intent     Descripción de lo que hace el comando
 * @property string      $syntax     Sintaxis con <PLACEHOLDER>
 * @property string|null $example    Ejemplo concreto
 * @property string|null $version_min
 * @property string|null $version_max
 * @property string|null $notes
 * @property bool        $active
 */
class VendorCommand extends Model
{
    protected $fillable = [
        'vendor_id',
        'feature_id',
        'intent',
        'syntax',
        'example',
        'version_min',
        'version_max',
        'notes',
        'active',
    ];

    protected $casts = [
        'active' => 'boolean',
    ];

    // ─── Relaciones ───────────────────────────────────────────────

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    public function feature(): BelongsTo
    {
        return $this->belongsTo(Feature::class);
    }

    // ─── Scopes ───────────────────────────────────────────────────

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('active', true);
    }

    public function scopeForVendor(Builder $query, int|string $vendor): Builder
    {
        if (is_string($vendor)) {
            return $query->whereHas('vendor', fn (Builder $q) => $q->where('slug', $vendor));
        }

        return $query->where('vendor_id', $vendor);
    }

    public function scopeForFeature(Builder $query, int|string $feature): Builder
    {
        if (is_string($feature)) {
            return $query->whereHas('feature', fn (Builder $q) => $q->where('slug', $feature));
        }

        return $query->where('feature_id', $feature);
    }

    // ─── Helpers ──────────────────────────────────────────────────

    /**
     * Devuelve todos los comandos activos de un vendor agrupados
     * por feature, listos para inyectar en el prompt del LLM.
     *
     * @return array<string, array<int, array{intent: string, syntax: string, example: string|null, notes: string|null}>>
     */
    public static function promptGroupedFor(string $vendorSlug): array
    {
        return static::query()
            ->active()
            ->forVendor($vendorSlug)
            ->with(['feature:id,slug,name'])
            ->get()
            ->groupBy(fn (self $cmd) => $cmd->feature->slug)
            ->map(fn ($cmds) => $cmds->map(fn (self $cmd) => [
                'intent'  => $cmd->intent,
                'syntax'  => $cmd->syntax,
                'example' => $cmd->example,
                'notes'   => $cmd->notes,
            ])->values()->all())
            ->all();
    }
}
