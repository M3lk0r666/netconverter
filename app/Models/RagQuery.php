<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Builder;

/**
 * Log de consultas RAG — para observabilidad y mejora continua.
 *
 * Registro inmutable (solo created_at).
 * Permite analizar la calidad del corpus RAG y detectar gaps.
 *
 * @property int         $id
 * @property int|null    $conversion_id
 * @property int|null    $source_vendor_id
 * @property int|null    $target_vendor_id
 * @property string      $query_text
 * @property array|null  $query_features
 * @property string      $retrieval_mode
 * @property string|null $embedding_model
 * @property int         $results_count
 * @property array|null  $result_scores
 * @property int|null    $processing_ms
 */
class RagQuery extends Model
{
    const UPDATED_AT = null;

    const MODE_EMBEDDING     = 'embedding';
    const MODE_FEATURE_VECTOR = 'feature_vector';
    const MODE_FULLTEXT      = 'fulltext';
    const MODE_HYBRID        = 'hybrid';

    protected $fillable = [
        'conversion_id',
        'source_vendor_id',
        'target_vendor_id',
        'query_text',
        'query_features',
        'retrieval_mode',
        'embedding_model',
        'results_count',
        'result_scores',
        'processing_ms',
    ];

    protected $casts = [
        'query_features' => 'array',
        'result_scores'  => 'array',
        'created_at'     => 'datetime',
    ];

    // ─── Relaciones ───────────────────────────────────────────────────

    public function conversion(): BelongsTo
    {
        return $this->belongsTo(Conversion::class);
    }

    public function sourceVendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class, 'source_vendor_id');
    }

    public function targetVendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class, 'target_vendor_id');
    }

    // ─── Scopes de analytics ──────────────────────────────────────────

    public function scopeNoResults(Builder $query): Builder
    {
        return $query->where('results_count', 0);
    }

    public function scopeByMode(Builder $query, string $mode): Builder
    {
        return $query->where('retrieval_mode', $mode);
    }

    // ─── Helpers ─────────────────────────────────────────────────────

    public function avgScore(): float
    {
        if (empty($this->result_scores)) return 0.0;
        $scores = array_column($this->result_scores, 'score');
        return empty($scores) ? 0.0 : (float) (array_sum($scores) / count($scores));
    }

    public function topScore(): float
    {
        if (empty($this->result_scores)) return 0.0;
        $scores = array_column($this->result_scores, 'score');
        return empty($scores) ? 0.0 : (float) max($scores);
    }

    /**
     * ¿Falló la recuperación? (0 resultados o score promedio muy bajo)
     */
    public function isLowQuality(float $threshold = 0.3): bool
    {
        return $this->results_count === 0 || $this->avgScore() < $threshold;
    }
}
