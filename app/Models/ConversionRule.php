<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Builder;

/**
 * Regla de conversión entre fabricantes.
 *
 * Cada regla documenta cómo transformar una funcionalidad de red
 * de un vendor origen a un vendor destino.
 *
 * Principio: almacena FUNCIONALIDAD e INTENCIÓN, no comandos literales.
 * La plantilla target_template describe el patrón esperado de salida,
 * usando variables entre llaves como {vlan_name}, {port}, {ip}.
 *
 * @property int         $id
 * @property int         $source_vendor_id
 * @property int         $target_vendor_id
 * @property int|null    $feature_id
 * @property string      $rule_name
 * @property int         $priority
 * @property string|null $condition_notes
 * @property string      $source_description
 * @property string      $target_template
 * @property string|null $target_notes
 * @property string|null $min_source_version
 * @property string|null $max_source_version
 * @property string|null $min_target_version
 * @property string|null $max_target_version
 * @property bool        $active
 */
class ConversionRule extends Model
{
    protected $fillable = [
        'source_vendor_id',
        'target_vendor_id',
        'feature_id',
        'rule_name',
        'priority',
        'condition_notes',
        'source_description',
        'target_template',
        'target_notes',
        'min_source_version',
        'max_source_version',
        'min_target_version',
        'max_target_version',
        'active',
    ];

    protected $casts = [
        'active'   => 'boolean',
        'priority' => 'integer',
    ];

    // ─── Relaciones ───────────────────────────────────────────────

    public function sourceVendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class, 'source_vendor_id');
    }

    public function targetVendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class, 'target_vendor_id');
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

    public function scopeForPair(Builder $query, int $sourceId, int $targetId): Builder
    {
        return $query->where('source_vendor_id', $sourceId)
                     ->where('target_vendor_id', $targetId);
    }

    public function scopeForFeatures(Builder $query, array $featureIds): Builder
    {
        return $query->where(function (Builder $q) use ($featureIds): void {
            $q->whereIn('feature_id', $featureIds)
              ->orWhereNull('feature_id');
        });
    }

    public function scopeByPriority(Builder $query): Builder
    {
        return $query->orderBy('priority')->orderBy('id');
    }

    // ─── Consultas de negocio ─────────────────────────────────────

    /**
     * Obtiene las reglas activas para un par de vendors y un conjunto de features,
     * ordenadas por prioridad, listas para inyectar en el prompt.
     *
     * @param  string   $sourceSlug  Slug del vendor origen
     * @param  string   $targetSlug  Slug del vendor destino
     * @param  string[] $featureSlugs Features detectadas por el parser
     * @return \Illuminate\Database\Eloquent\Collection
     */
    public static function forPrompt(
        string $sourceSlug,
        string $targetSlug,
        array  $featureSlugs = []
    ): \Illuminate\Database\Eloquent\Collection {
        $sourceVendor = Vendor::where('slug', $sourceSlug)->first();
        $targetVendor = Vendor::where('slug', $targetSlug)->first();

        if (! $sourceVendor || ! $targetVendor) {
            return collect();
        }

        $featureIds = Feature::whereIn('slug', $featureSlugs)->pluck('id')->toArray();

        return static::active()
            ->forPair($sourceVendor->id, $targetVendor->id)
            ->where(function (Builder $q) use ($featureIds): void {
                if (! empty($featureIds)) {
                    $q->whereIn('feature_id', $featureIds)
                      ->orWhereNull('feature_id');
                } else {
                    $q->whereNull('feature_id');
                }
            })
            ->with(['feature:id,slug,name'])
            ->byPriority()
            ->get();
    }

    /**
     * Formatea las reglas para incluir en el prompt del LLM.
     *
     * @param  \Illuminate\Database\Eloquent\Collection $rules
     * @return array  Array de arrays ['feature', 'rule_name', 'source', 'template', 'notes']
     */
    public static function toPromptArray(\Illuminate\Database\Eloquent\Collection $rules): array
    {
        return $rules->map(fn (self $rule) => [
            'feature'          => $rule->feature?->slug ?? 'general',
            'rule_name'        => $rule->rule_name,
            'priority'         => $rule->priority,
            'condition'        => $rule->condition_notes,
            'source_intent'    => $rule->source_description,
            'target_template'  => $rule->target_template,
            'notes'            => $rule->target_notes,
        ])->values()->all();
    }
}
