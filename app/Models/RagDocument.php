<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Builder;

/**
 * Documento del corpus RAG.
 *
 * Unifica todas las fuentes de conocimiento de conversión:
 * referencias manuales, conversiones validadas y ejemplos de migración.
 *
 * El campo embedding almacena el vector flotante generado por EmbeddingService.
 * El campo summary_text es el texto que se envió al modelo de embedding —
 * no la configuración de red completa sino un resumen semántico estructurado.
 *
 * @property int         $id
 * @property string      $source_type
 * @property int|null    $source_id
 * @property int         $source_vendor_id
 * @property int         $target_vendor_id
 * @property string      $title
 * @property string|null $equipment_type
 * @property string|null $role
 * @property array|null  $feature_tags
 * @property string      $summary_text
 * @property string|null $source_config_excerpt
 * @property string|null $target_config_excerpt
 * @property string|null $conversion_notes
 * @property array|null  $embedding
 * @property string|null $embedding_model
 * @property int|null    $embedding_dim
 * @property string|null $embedding_updated_at
 * @property int         $quality_score
 * @property bool        $validated
 * @property bool        $active
 */
class RagDocument extends Model
{
    // ─── Constantes de source_type ────────────────────────────────────

    const SOURCE_REFERENCE        = 'reference_config';
    const SOURCE_CONVERSION       = 'conversion';
    const SOURCE_MIGRATION_EXAMPLE = 'migration_example';
    const SOURCE_MANUAL           = 'manual';

    // Modelos de embedding reconocidos
    const MODEL_NOMIC       = 'nomic-embed-text';
    const MODEL_MXBAI       = 'mxbai-embed-large';
    const MODEL_FEATURE_VEC = 'feature-vector-v1';

    protected $fillable = [
        'source_type',
        'source_id',
        'source_vendor_id',
        'target_vendor_id',
        'title',
        'equipment_type',
        'role',
        'feature_tags',
        'summary_text',
        'source_config_excerpt',
        'target_config_excerpt',
        'conversion_notes',
        'embedding',
        'embedding_model',
        'embedding_dim',
        'embedding_updated_at',
        'quality_score',
        'validated',
        'active',
    ];

    protected $casts = [
        'feature_tags'        => 'array',
        'embedding'           => 'array',
        'validated'           => 'boolean',
        'active'              => 'boolean',
        'embedding_updated_at' => 'datetime',
    ];

    // ─── Relaciones ───────────────────────────────────────────────────

    public function sourceVendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class, 'source_vendor_id');
    }

    public function targetVendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class, 'target_vendor_id');
    }

    // ─── Scopes ───────────────────────────────────────────────────────

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('active', true);
    }

    public function scopeValidated(Builder $query): Builder
    {
        return $query->where('validated', true);
    }

    public function scopeForPair(Builder $query, int $sourceId, int $targetId): Builder
    {
        return $query->where('source_vendor_id', $sourceId)
                     ->where('target_vendor_id', $targetId);
    }

    public function scopeWithEmbedding(Builder $query, ?string $model = null): Builder
    {
        $q = $query->whereNotNull('embedding');
        if ($model) {
            $q->where('embedding_model', $model);
        }
        return $q;
    }

    public function scopeForEquipmentType(Builder $query, ?string $type): Builder
    {
        if (! $type) return $query;
        return $query->where('equipment_type', $type);
    }

    public function scopeByQuality(Builder $query): Builder
    {
        return $query->orderByDesc('quality_score')
                     ->orderByDesc('validated');
    }

    // ─── Helpers de similitud ─────────────────────────────────────────

    /**
     * Calcula similitud coseno entre este documento y un vector de consulta.
     *
     * @param  float[]  $queryVector  Vector de la consulta (mismo modelo y dimensión)
     * @return float    Score [0.0, 1.0] — 1.0 = idénticos
     */
    public function cosineSimilarity(array $queryVector): float
    {
        $docVector = $this->embedding;

        if (empty($docVector) || empty($queryVector)) return 0.0;
        if (count($docVector) !== count($queryVector)) return 0.0;

        $dotProduct  = 0.0;
        $normDoc     = 0.0;
        $normQuery   = 0.0;

        foreach ($docVector as $i => $dVal) {
            $qVal        = $queryVector[$i] ?? 0.0;
            $dotProduct += $dVal * $qVal;
            $normDoc    += $dVal * $dVal;
            $normQuery  += $qVal * $qVal;
        }

        $denom = sqrt($normDoc) * sqrt($normQuery);
        if ($denom < 1e-10) return 0.0;

        return (float) ($dotProduct / $denom);
    }

    /**
     * ¿Tiene embedding generado con el modelo especificado?
     */
    public function hasEmbedding(?string $model = null): bool
    {
        if (empty($this->embedding)) return false;
        if ($model && $this->embedding_model !== $model) return false;
        return true;
    }

    /**
     * Extrae el excerpt de un config (primeras N líneas, máximo M chars).
     */
    public static function makeExcerpt(string $config, int $maxLines = 30, int $maxChars = 1500): string
    {
        $lines = array_slice(explode("\n", $config), 0, $maxLines);
        $text  = implode("\n", $lines);
        return mb_substr($text, 0, $maxChars);
    }

    // ─── Factory methods ─────────────────────────────────────────────

    /**
     * Crea o actualiza un RagDocument desde un ReferenceConfig.
     */
    public static function fromReferenceConfig(ReferenceConfig $ref): self
    {
        return static::updateOrCreate(
            ['source_type' => self::SOURCE_REFERENCE, 'source_id' => $ref->id],
            [
                'source_vendor_id'     => $ref->vendor_id ?? static::resolveVendorId($ref->vendor ?? ''),
                'target_vendor_id'     => static::resolveVendorId('extreme-exos'),
                'title'                => $ref->name ?? "Referencia #{$ref->id}",
                'equipment_type'       => $ref->equipment_type ?? null,
                'role'                 => null,
                'feature_tags'         => $ref->tags ?? [],
                'summary_text'         => static::buildSummaryFromReference($ref),
                'source_config_excerpt' => static::makeExcerpt($ref->source_config ?? ''),
                'target_config_excerpt' => static::makeExcerpt($ref->target_config ?? ''),
                'conversion_notes'     => null,
                'quality_score'        => 4,
                'validated'            => true,
                'active'               => true,
            ]
        );
    }

    /**
     * Crea o actualiza un RagDocument desde una Conversion validada.
     */
    public static function fromConversion(Conversion $conv): self
    {
        $featureTags = is_array($conv->features_detected) ? $conv->features_detected : [];

        return static::updateOrCreate(
            ['source_type' => self::SOURCE_CONVERSION, 'source_id' => $conv->id],
            [
                'source_vendor_id'     => static::resolveVendorId($conv->vendor_slug ?? $conv->vendor ?? ''),
                'target_vendor_id'     => static::resolveVendorId('extreme-exos'),
                'title'                => "Conversión #{$conv->id} — " . ($conv->vendor_slug ?? $conv->vendor),
                'equipment_type'       => null,
                'role'                 => $conv->role ?? null,
                'feature_tags'         => $featureTags,
                'summary_text'         => static::buildSummaryFromConversion($conv),
                'source_config_excerpt' => static::makeExcerpt($conv->source_config ?? ''),
                'target_config_excerpt' => static::makeExcerpt($conv->result_config ?? ''),
                'conversion_notes'     => $conv->notes ?? null,
                'quality_score'        => 3,
                'validated'            => true,
                'active'               => true,
            ]
        );
    }

    // ─── Builders de summary_text ─────────────────────────────────────

    private static function buildSummaryFromReference(ReferenceConfig $ref): string
    {
        $lines = [];
        $lines[] = "Título: " . ($ref->name ?? 'Sin nombre');
        $lines[] = "Tipo de equipo: " . ($ref->equipment_type ?? 'desconocido');
        if (! empty($ref->tags)) {
            $lines[] = "Features: " . implode(', ', (array) $ref->tags);
        }
        if ($ref->source_config) {
            // Analizar líneas clave del config origen para enrichir el summary
            $lines[] = static::extractKeyFacts($ref->source_config);
        }
        return implode("\n", array_filter($lines));
    }

    private static function buildSummaryFromConversion(Conversion $conv): string
    {
        $lines = [];
        $lines[] = "Vendor origen: " . ($conv->vendor_slug ?? $conv->vendor ?? '?');
        $lines[] = "Rol: " . ($conv->role ?? 'desconocido');

        if (! empty($conv->features_detected)) {
            $lines[] = "Features detectadas: " . implode(', ', (array) $conv->features_detected);
        }

        // Usar el modelo intermedio si está disponible
        if (! empty($conv->intermediate_model)) {
            $model = $conv->intermediate_model;
            if (isset($model['vlans'])) {
                $lines[] = "VLANs: " . count($model['vlans']);
            }
            if (isset($model['interfaces'])) {
                $lines[] = "Interfaces: " . count($model['interfaces']);
            }
        }

        return implode("\n", array_filter($lines));
    }

    /**
     * Extrae hechos clave de un config de texto para enriquecer el summary.
     * Solo inspecciona las primeras 50 líneas para mantener velocidad.
     */
    public static function extractKeyFacts(string $config, int $maxLines = 50): string
    {
        $facts    = [];
        $lines    = array_slice(explode("\n", $config), 0, $maxLines);
        $vlans    = [];
        $features = [];

        foreach ($lines as $line) {
            $trimmed = trim($line);
            if (preg_match('/^hostname\s+(\S+)/i', $trimmed, $m)) {
                $facts[] = "Hostname: {$m[1]}";
            } elseif (preg_match('/^vlan\s+(\d+)/i', $trimmed, $m)) {
                $vlans[] = $m[1];
            } elseif (preg_match('/^router\s+(ospf|bgp|rip)/i', $trimmed, $m)) {
                $features[] = strtoupper($m[1]);
            } elseif (preg_match('/^spanning-tree mode\s+(\S+)/i', $trimmed, $m)) {
                $features[] = 'STP-' . strtoupper($m[1]);
            } elseif (preg_match('/channel-group/i', $trimmed)) {
                $features[] = 'LACP';
            } elseif (preg_match('/standby|vrrp/i', $trimmed)) {
                $features[] = 'VRRP/HSRP';
            }
        }

        if (! empty($vlans)) {
            $facts[] = "VLANs encontradas: " . implode(',', array_unique($vlans));
        }
        if (! empty($features)) {
            $facts[] = "Protocolos detectados: " . implode(', ', array_unique($features));
        }

        return implode(' | ', $facts);
    }

    private static function resolveVendorId(string $slug): int
    {
        static $cache = [];
        if (! isset($cache[$slug])) {
            $cache[$slug] = Vendor::where('slug', $slug)->value('id') ?? 1;
        }
        return $cache[$slug];
    }
}
