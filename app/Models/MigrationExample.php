<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Builder;

/**
 * Ejemplo de migración validado.
 * Reemplaza ReferenceConfig con soporte de modelo intermedio y validación.
 *
 * Usado por el RAG Engine para inyectar ejemplos reales de conversión
 * al prompt del LLM, filtrados por vendor, tipo de equipo y features detectadas.
 *
 * @property int         $id
 * @property int         $source_vendor_id
 * @property int         $target_vendor_id
 * @property string      $name
 * @property string      $equipment_type
 * @property string      $source_config
 * @property string      $target_config
 * @property array|null  $intermediate_model
 * @property array|null  $features_detected
 * @property int|null    $validation_score
 * @property array|null  $validation_report
 * @property string|null $notes
 * @property bool        $active
 */
class MigrationExample extends Model
{
    protected $fillable = [
        'source_vendor_id',
        'target_vendor_id',
        'name',
        'equipment_type',
        'source_config',
        'target_config',
        'intermediate_model',
        'features_detected',
        'validation_score',
        'validation_report',
        'notes',
        'active',
    ];

    protected $casts = [
        'intermediate_model' => 'array',
        'features_detected'  => 'array',
        'validation_report'  => 'array',
        'active'             => 'boolean',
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

    // ─── Scopes ───────────────────────────────────────────────────

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('active', true);
    }

    public function scopeValidated(Builder $query): Builder
    {
        return $query->whereNotNull('validation_score')
                     ->where('validation_score', '>=', 70);
    }

    public function scopeForPair(Builder $query, int $sourceId, int $targetId): Builder
    {
        return $query->where('source_vendor_id', $sourceId)
                     ->where('target_vendor_id', $targetId);
    }

    public function scopeForEquipmentType(Builder $query, string $type): Builder
    {
        return $query->where('equipment_type', $type);
    }

    // ─── Helpers ──────────────────────────────────────────────────

    /**
     * Tipos de equipo disponibles con etiquetas.
     */
    public static function equipmentTypes(): array
    {
        return [
            'access'       => 'Acceso',
            'distribution' => 'Distribución',
            'core'         => 'Core',
            'border'       => 'Border',
            'stack'        => 'Stack / Apilado',
        ];
    }

    /**
     * Busca los N ejemplos más relevantes para el RAG.
     * Prioriza: mismo tipo de equipo → features coincidentes → score más alto.
     *
     * @param  array<string>  $featuresDetected  slugs de features del equipo origen
     * @return \Illuminate\Database\Eloquent\Collection<int, static>
     */
    public static function findForRag(
        int    $sourceVendorId,
        int    $targetVendorId,
        string $equipmentType,
        array  $featuresDetected = [],
        int    $limit = 3
    ): \Illuminate\Database\Eloquent\Collection {
        return static::query()
            ->active()
            ->forPair($sourceVendorId, $targetVendorId)
            ->orderByRaw("CASE WHEN equipment_type = ? THEN 0 ELSE 1 END", [$equipmentType])
            ->orderByDesc('validation_score')
            ->limit($limit * 3) // traer más para filtrar por features
            ->get()
            ->sortByDesc(function (self $example) use ($featuresDetected): int {
                // Ordenar por cantidad de features coincidentes
                if (empty($featuresDetected) || empty($example->features_detected)) {
                    return 0;
                }

                return count(array_intersect($featuresDetected, $example->features_detected));
            })
            ->take($limit)
            ->values();
    }

    /**
     * Formatea el ejemplo para inyección en el prompt del LLM.
     */
    public function toPromptArray(): array
    {
        return [
            'name'            => $this->name,
            'equipment_type'  => $this->equipment_type,
            'features'        => $this->features_detected ?? [],
            'source_config'   => $this->source_config,
            'target_config'   => $this->target_config,
            'validation_score'=> $this->validation_score,
        ];
    }

    /**
     * Indica si el ejemplo tiene score de validación aceptable.
     */
    public function isHighQuality(): bool
    {
        return $this->validation_score !== null && $this->validation_score >= 85;
    }
}
