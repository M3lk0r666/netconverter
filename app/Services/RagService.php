<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Conversion;
use App\Models\RagDocument;
use App\Models\RagQuery;
use App\Models\ReferenceConfig;
use App\Models\Vendor;
use App\NetworkModel\NetworkDevice;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * RagService — Motor de Recuperación Aumentada para Generación.
 *
 * ┌─────────────────────────────────────────────────────────────────────┐
 * │  FLUJO COMPLETO RAG                                                 │
 * │                                                                     │
 * │  1. INPUT: NetworkDevice (modelo intermedio del parser)             │
 * │            + source_vendor_slug + target_vendor_slug                │
 * │                                                                     │
 * │  2. BUILD QUERY:                                                    │
 * │     EmbeddingService::buildSummaryText(device.meta)                 │
 * │         → summary_text (texto semántico de la consulta)             │
 * │                                                                     │
 * │  3. EMBED QUERY:                                                    │
 * │     EmbeddingService::embed(summary_text)                           │
 * │         → query_vector float[]                                      │
 * │                                                                     │
 * │  4. PRE-FILTRO (MySQL):                                             │
 * │     rag_documents WHERE                                             │
 * │       source_vendor_id = X                                          │
 * │       AND target_vendor_id = Y                                      │
 * │       AND active = true AND validated = true                        │
 * │       AND embedding_model = active_model (si hay embeddings)        │
 * │                                                                     │
 * │  5. RANKING (PHP, in-memory):                                       │
 * │     Para cada documento: cosine_similarity(query_vector, doc.emb)   │
 * │     Ordenar DESC → Top-K (default: 3)                               │
 * │                                                                     │
 * │  6. FALLBACK (si < K resultados con embedding):                     │
 * │     MySQL FULLTEXT MATCH(summary_text, title) AGAINST (features)    │
 * │                                                                     │
 * │  7. OUTPUT:                                                         │
 * │     buildRagContext(top_k_docs) → string (bloque para el prompt)    │
 * │                                                                     │
 * │  8. LOG: RagQuery registra métricas de la consulta                  │
 * └─────────────────────────────────────────────────────────────────────┘
 *
 * Parámetros ajustables via config:
 *   netconverter.rag_top_k              = 3  (documentos a recuperar)
 *   netconverter.rag_min_score          = 0.15 (score mínimo para incluir)
 *   netconverter.rag_include_unvalidated = false
 */
class RagService
{
    private const DEFAULT_TOP_K    = 3;
    private const MIN_SCORE        = 0.15;
    private const EXCERPT_MAX_LINES = 60;

    public function __construct(
        private readonly EmbeddingService $embedder
    ) {}

    // ─── API principal ────────────────────────────────────────────────

    /**
     * Punto de entrada principal del pipeline RAG.
     *
     * Recibe el modelo intermedio del dispositivo a convertir y
     * devuelve un string listo para inyectar en el prompt del LLM.
     *
     * @param  NetworkDevice|null $device          Modelo intermedio (opcional)
     * @param  string             $sourceVendorSlug Vendor origen
     * @param  string             $targetVendorSlug Vendor destino
     * @param  array              $context          Contexto extra del wizard
     * @param  int|null           $conversionId     Para loguear en rag_queries
     * @return string             Bloque RAG para el prompt
     */
    public function buildRagContext(
        ?NetworkDevice $device,
        string         $sourceVendorSlug,
        string         $targetVendorSlug,
        array          $context    = [],
        ?int           $conversionId = null
    ): string {
        $startMs = (int) (microtime(true) * 1000);

        // 1. Construir texto de consulta
        $queryText = $this->buildQueryText($device, $sourceVendorSlug, $targetVendorSlug, $context);

        // 2. Recuperar documentos relevantes
        [$docs, $scores, $mode] = $this->retrieve(
            queryText:     $queryText,
            sourceSlug:    $sourceVendorSlug,
            targetSlug:    $targetVendorSlug,
            equipmentType: $context['equipment_type'] ?? null,
            topK:          config('netconverter.rag_top_k', self::DEFAULT_TOP_K)
        );

        $elapsedMs = (int) (microtime(true) * 1000) - $startMs;

        // 3. Loguear la consulta (analytics)
        $this->logQuery(
            queryText:    $queryText,
            sourceSlug:   $sourceVendorSlug,
            targetSlug:   $targetVendorSlug,
            features:     $device ? $device->detectedFeatures() : ($context['features'] ?? []),
            mode:         $mode,
            docs:         $docs,
            scores:       $scores,
            processingMs: $elapsedMs,
            conversionId: $conversionId
        );

        if (empty($docs)) {
            Log::info('RagService: sin resultados para esta consulta', [
                'source' => $sourceVendorSlug,
                'target' => $targetVendorSlug,
                'mode'   => $mode,
            ]);
            return '';
        }

        // 4. Formatear contexto para el prompt
        return $this->formatRagBlock($docs, $scores);
    }

    /**
     * Indexa un documento en el corpus RAG.
     * Genera su embedding y lo almacena.
     *
     * @param  RagDocument  $doc  Documento ya creado (sin embedding)
     * @return RagDocument        Documento con embedding almacenado
     */
    public function indexDocument(RagDocument $doc): RagDocument
    {
        $result = $this->embedder->embed($doc->summary_text);

        $doc->update([
            'embedding'           => $result['vector'],
            'embedding_model'     => $result['model'],
            'embedding_dim'       => $result['dim'],
            'embedding_updated_at' => now(),
        ]);

        return $doc;
    }

    /**
     * Indexa una Conversion validada en el corpus RAG.
     * Genera el documento, lo persiste y genera su embedding.
     */
    public function indexFromConversion(Conversion $conv): ?RagDocument
    {
        if (! $conv->validated || empty($conv->result_config)) {
            return null;
        }

        try {
            // Construir summary_text enriquecido con el modelo intermedio
            $summaryText = $this->buildSummaryFromConversion($conv);

            $doc = RagDocument::updateOrCreate(
                ['source_type' => RagDocument::SOURCE_CONVERSION, 'source_id' => $conv->id],
                [
                    'source_vendor_id'      => $this->resolveVendorId($conv->vendor_slug ?? $conv->vendor ?? ''),
                    'target_vendor_id'      => $this->resolveVendorId('extreme-exos'),
                    'title'                 => "Conv. #{$conv->id} — {$conv->vendor}/{$conv->role}",
                    'role'                  => $conv->role,
                    'feature_tags'          => $conv->features_detected ?? [],
                    'summary_text'          => $summaryText,
                    'source_config_excerpt' => RagDocument::makeExcerpt($conv->source_config ?? ''),
                    'target_config_excerpt' => RagDocument::makeExcerpt($conv->result_config ?? ''),
                    'conversion_notes'      => $conv->notes ?? null,
                    'quality_score'         => 3,
                    'validated'             => true,
                    'active'                => true,
                ]
            );

            return $this->indexDocument($doc);
        } catch (\Throwable $e) {
            Log::error('RagService: error indexando conversión', [
                'conversion_id' => $conv->id,
                'error'         => $e->getMessage(),
            ]);
            return null;
        }
    }

    /**
     * Indexa una ReferenceConfig en el corpus RAG.
     */
    public function indexFromReference(ReferenceConfig $ref): ?RagDocument
    {
        try {
            $doc = RagDocument::fromReferenceConfig($ref);
            return $this->indexDocument($doc);
        } catch (\Throwable $e) {
            Log::error('RagService: error indexando referencia', [
                'reference_id' => $ref->id,
                'error'        => $e->getMessage(),
            ]);
            return null;
        }
    }

    /**
     * Re-indexa TODOS los documentos del corpus.
     * Útil al cambiar el modelo de embedding.
     *
     * @param  bool      $force  Si true, re-genera incluso los que ya tienen embedding
     * @param  callable|null $onProgress  Callback($current, $total) para progreso
     * @return array{indexed: int, skipped: int, errors: int}
     */
    public function reindexAll(bool $force = false, ?callable $onProgress = null): array
    {
        $query = RagDocument::active();
        if (! $force) {
            $query->whereNull('embedding');
        }

        $total   = $query->count();
        $indexed = 0;
        $skipped = 0;
        $errors  = 0;

        $query->chunk(50, function ($docs) use (&$indexed, &$skipped, &$errors, &$total, $onProgress) {
            foreach ($docs as $doc) {
                try {
                    $this->indexDocument($doc);
                    $indexed++;
                } catch (\Throwable $e) {
                    Log::warning("RagService: error re-indexando doc #{$doc->id}", [
                        'error' => $e->getMessage(),
                    ]);
                    $errors++;
                }

                if ($onProgress) {
                    $onProgress($indexed + $skipped + $errors, $total);
                }
            }
        });

        return compact('indexed', 'skipped', 'errors');
    }

    // ─── Recuperación ─────────────────────────────────────────────────

    /**
     * Pipeline de recuperación con fallback escalonado.
     *
     * @return array{0: RagDocument[], 1: float[], 2: string}
     *         [documentos, scores, modo_usado]
     */
    private function retrieve(
        string  $queryText,
        string  $sourceSlug,
        string  $targetSlug,
        ?string $equipmentType,
        int     $topK
    ): array {
        $sourceId = $this->resolveVendorId($sourceSlug);
        $targetId = $this->resolveVendorId($targetSlug);

        if ($sourceId === 0 || $targetId === 0) {
            return [[], [], 'no_vendor'];
        }

        // ── Intento 1: Cosine similarity con embeddings ───────────
        [$docs, $scores] = $this->retrieveByEmbedding(
            $queryText, $sourceId, $targetId, $equipmentType, $topK
        );

        if (! empty($docs)) {
            return [$docs, $scores, $this->embedder->isOllamaEmbeddingAvailable()
                ? RagQuery::MODE_EMBEDDING
                : RagQuery::MODE_FEATURE_VECTOR
            ];
        }

        // ── Intento 2: FULLTEXT keyword search ────────────────────
        [$docs, $scores] = $this->retrieveByFulltext(
            $queryText, $sourceId, $targetId, $topK
        );

        if (! empty($docs)) {
            return [$docs, $scores, RagQuery::MODE_FULLTEXT];
        }

        // ── Intento 3: Fallback por calidad + features ────────────
        [$docs, $scores] = $this->retrieveByQuality(
            $sourceId, $targetId, $topK
        );

        return [$docs, $scores, 'quality_fallback'];
    }

    /**
     * Recuperación por cosine similarity sobre embeddings almacenados.
     *
     * Flujo:
     *   1. Generar embedding del query_text
     *   2. Cargar documentos del par de vendors (con embedding compatible)
     *   3. Calcular cosine similarity en PHP (in-memory)
     *   4. Filtrar por MIN_SCORE y devolver Top-K
     */
    private function retrieveByEmbedding(
        string  $queryText,
        int     $sourceId,
        int     $targetId,
        ?string $equipmentType,
        int     $topK
    ): array {
        // Generar embedding del query
        $embResult   = $this->embedder->embed($queryText);
        $queryVector = $embResult['vector'];
        $activeModel = $embResult['model'];

        // Cargar candidatos pre-filtrados
        $candidates = RagDocument::active()
            ->validated()
            ->forPair($sourceId, $targetId)
            ->withEmbedding($activeModel)
            ->forEquipmentType($equipmentType)
            ->get(['id', 'title', 'embedding', 'quality_score',
                   'source_config_excerpt', 'target_config_excerpt', 'conversion_notes',
                   'feature_tags', 'role', 'equipment_type']);

        if ($candidates->isEmpty()) {
            return [[], []];
        }

        // Calcular similitud para cada candidato
        $scored = $candidates
            ->map(function (RagDocument $doc) use ($queryVector) {
                return [
                    'doc'   => $doc,
                    'score' => EmbeddingService::cosine($queryVector, $doc->embedding ?? []),
                ];
            })
            ->filter(fn ($item) => $item['score'] >= self::MIN_SCORE)
            ->sortByDesc('score')
            ->take($topK)
            ->values();

        $docs   = $scored->pluck('doc')->all();
        $scores = $scored->pluck('score')->all();

        return [$docs, $scores];
    }

    /**
     * Recuperación por MySQL FULLTEXT search (fallback).
     * Usa las features detectadas como query de búsqueda.
     */
    private function retrieveByFulltext(
        string $queryText,
        int    $sourceId,
        int    $targetId,
        int    $topK
    ): array {
        try {
            // Extraer las palabras más relevantes (features y protocolos)
            $searchTerms = $this->extractSearchTerms($queryText);
            if (empty($searchTerms)) {
                return [[], []];
            }

            $termStr = implode(' ', $searchTerms);

            $docs = RagDocument::active()
                ->forPair($sourceId, $targetId)
                ->whereRaw(
                    'MATCH(summary_text, title) AGAINST(? IN BOOLEAN MODE)',
                    ['+' . implode(' +', $searchTerms)]
                )
                ->orderByRaw(
                    'MATCH(summary_text, title) AGAINST(? IN BOOLEAN MODE) DESC',
                    [$termStr]
                )
                ->limit($topK)
                ->get();

            $scores = array_fill(0, $docs->count(), 0.5); // score simbólico para fulltext

            return [$docs->all(), $scores];
        } catch (\Throwable $e) {
            Log::warning('RagService: FULLTEXT search falló', ['error' => $e->getMessage()]);
            return [[], []];
        }
    }

    /**
     * Fallback final: ordenar por quality_score + validated.
     */
    private function retrieveByQuality(int $sourceId, int $targetId, int $topK): array
    {
        $docs = RagDocument::active()
            ->forPair($sourceId, $targetId)
            ->byQuality()
            ->limit($topK)
            ->get()
            ->all();

        $scores = array_fill(0, count($docs), 0.0);

        return [$docs, $scores];
    }

    // ─── Formateo del contexto RAG ────────────────────────────────────

    /**
     * Convierte los documentos recuperados en el bloque de texto
     * que se inyecta en el prompt del LLM.
     *
     * @param  RagDocument[]  $docs
     * @param  float[]        $scores
     * @return string
     */
    private function formatRagBlock(array $docs, array $scores): string
    {
        $lines   = [];
        $lines[] = '=== EJEMPLOS DE MIGRACIONES SIMILARES VALIDADAS ===';
        $lines[] = 'Usa estos ejemplos como guía de estilo y sintaxis para la conversión.';
        $lines[] = '';

        foreach ($docs as $idx => $doc) {
            $num      = $idx + 1;
            $score    = isset($scores[$idx]) ? round($scores[$idx] * 100, 1) : '?';
            $title    = $doc->title;
            $role     = $doc->role ? " [{$doc->role}]" : '';
            $type     = $doc->equipment_type ? " — {$doc->equipment_type}" : '';
            $features = ! empty($doc->feature_tags)
                ? ' — Features: ' . implode(', ', (array) $doc->feature_tags)
                : '';

            $lines[] = "--- Ejemplo {$num}: {$title}{$role}{$type}{$features} (similitud: {$score}%) ---";

            if (! empty($doc->source_config_excerpt)) {
                $lines[] = 'ORIGEN:';
                $lines[] = '```';
                $lines[] = $doc->source_config_excerpt;
                $lines[] = '```';
            }

            if (! empty($doc->target_config_excerpt)) {
                $lines[] = 'DESTINO:';
                $lines[] = '```';
                $lines[] = $doc->target_config_excerpt;
                $lines[] = '```';
            }

            if (! empty($doc->conversion_notes)) {
                $lines[] = 'Notas de conversión:';
                $lines[] = $doc->conversion_notes;
            }

            $lines[] = '';
        }

        $lines[] = '=== FIN DE EJEMPLOS ===';

        return implode("\n", $lines);
    }

    // ─── Helpers ─────────────────────────────────────────────────────

    /**
     * Construye el summary_text de la consulta desde el NetworkDevice.
     */
    private function buildQueryText(
        ?NetworkDevice $device,
        string         $sourceSlug,
        string         $targetSlug,
        array          $context
    ): string {
        $meta = [
            'source_vendor' => $sourceSlug,
            'target_vendor' => $targetSlug,
        ];

        if ($device) {
            $summary       = $device->summary();
            $meta['role']            = $summary['role'] ?? null;
            $meta['hostname']        = $summary['hostname'] ?? null;
            $meta['features']        = $summary['features'] ?? [];
            $meta['vlan_count']      = $summary['vlan_count'] ?? 0;
            $meta['interface_count'] = count($device->interfaces);
            $meta['has_routing']     = ! empty($device->routes) || ! empty($device->ospf);
        } else {
            $meta['features']      = $context['features'] ?? [];
            $meta['equipment_type'] = $context['equipment_type'] ?? null;
            $meta['role']          = $context['role'] ?? null;
        }

        return EmbeddingService::buildSummaryText($meta);
    }

    /**
     * Construye summary_text para una Conversion validada.
     * Incluye datos del modelo intermedio si está disponible.
     */
    private function buildSummaryFromConversion(Conversion $conv): string
    {
        $meta = [
            'source_vendor' => $conv->vendor_slug ?? $conv->vendor ?? '?',
            'target_vendor' => 'extreme-exos',
            'role'          => $conv->role ?? null,
            'features'      => $conv->features_detected ?? [],
        ];

        if (! empty($conv->intermediate_model)) {
            $model = $conv->intermediate_model;
            $meta['vlan_count']      = count($model['vlans'] ?? []);
            $meta['interface_count'] = count($model['interfaces'] ?? []);
            $meta['hostname']        = $model['hostname'] ?? null;
        }

        // Usar el extracto del config como enriquecimiento adicional
        $meta['config_excerpt'] = RagDocument::makeExcerpt($conv->source_config ?? '', 20, 400);

        return EmbeddingService::buildSummaryText($meta);
    }

    /**
     * Extrae términos de búsqueda relevantes del query_text.
     * Usado para el fallback FULLTEXT.
     */
    private function extractSearchTerms(string $text): array
    {
        $terms = [];
        $networkKeywords = [
            'vlan', 'lacp', 'ospf', 'bgp', 'vrrp', 'hsrp', 'stp', 'mstp',
            'acl', 'qos', 'snmp', 'ntp', 'syslog', 'ssh', 'trunk', 'access',
            'routing', 'static', 'dhcp', 'tacacs', 'radius', 'management',
        ];

        $textLower = strtolower($text);
        foreach ($networkKeywords as $kw) {
            if (str_contains($textLower, $kw)) {
                $terms[] = $kw;
            }
        }

        return array_unique($terms);
    }

    /**
     * Registra la consulta RAG para analytics.
     */
    private function logQuery(
        string  $queryText,
        string  $sourceSlug,
        string  $targetSlug,
        array   $features,
        string  $mode,
        array   $docs,
        array   $scores,
        int     $processingMs,
        ?int    $conversionId
    ): void {
        try {
            $resultScores = [];
            foreach ($docs as $i => $doc) {
                $resultScores[] = [
                    'doc_id' => $doc->id,
                    'score'  => round($scores[$i] ?? 0.0, 4),
                    'title'  => $doc->title,
                ];
            }

            RagQuery::create([
                'conversion_id'    => $conversionId,
                'source_vendor_id' => $this->resolveVendorId($sourceSlug),
                'target_vendor_id' => $this->resolveVendorId($targetSlug),
                'query_text'       => mb_substr($queryText, 0, 500),
                'query_features'   => $features,
                'retrieval_mode'   => $mode,
                'embedding_model'  => $this->embedder->activeModel(),
                'results_count'    => count($docs),
                'result_scores'    => $resultScores,
                'processing_ms'    => $processingMs,
            ]);
        } catch (\Throwable $e) {
            // El log nunca debe interrumpir el pipeline
            Log::warning('RagService: error al loguear query', ['error' => $e->getMessage()]);
        }
    }

    private function resolveVendorId(string $slug): int
    {
        static $cache = [];
        if (! isset($cache[$slug])) {
            $cache[$slug] = Vendor::where('slug', $slug)->value('id') ?? 0;
        }
        return $cache[$slug];
    }
}
