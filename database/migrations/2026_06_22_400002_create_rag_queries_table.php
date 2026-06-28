<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Log de consultas RAG para analytics y mejora continua.
 *
 * Permite responder:
 *   - ¿Qué consultas recuperaron 0 resultados? (corpus incompleto)
 *   - ¿Qué similarity scores se están obteniendo? (calidad del corpus)
 *   - ¿Qué combinaciones vendor/feature son más frecuentes? (priorizar)
 *   - ¿El modo embedding u offline es más usado? (infraestructura)
 *
 * No afecta el pipeline de conversión — es solo observabilidad.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rag_queries', static function (Blueprint $table): void {
            $table->id();

            // Conversión que originó esta consulta RAG
            $table->foreignId('conversion_id')
                  ->nullable()
                  ->constrained('conversions')
                  ->nullOnDelete();

            // Par de vendors de la consulta
            $table->foreignId('source_vendor_id')
                  ->nullable()
                  ->constrained('vendors')
                  ->nullOnDelete();

            $table->foreignId('target_vendor_id')
                  ->nullable()
                  ->constrained('vendors')
                  ->nullOnDelete();

            // Texto del summary_text que se convirtió en embedding
            $table->text('query_text');

            // Features detectadas en el documento de consulta
            $table->json('query_features')->nullable();

            // Modo de recuperación usado
            $table->enum('retrieval_mode', ['embedding', 'feature_vector', 'fulltext', 'hybrid'])
                  ->default('feature_vector');

            // Modelo de embedding usado (null si fue fallback)
            $table->string('embedding_model', 100)->nullable();

            // Cuántos documentos se recuperaron
            $table->unsignedTinyInteger('results_count')->default(0);

            // Scores de los resultados recuperados (para monitoreo de calidad)
            // Estructura: [{"doc_id": 1, "score": 0.87, "title": "..."}]
            $table->json('result_scores')->nullable();

            // Tiempo de procesamiento (ms)
            $table->unsignedSmallInteger('processing_ms')->nullable();

            $table->timestamp('created_at')->useCurrent();

            $table->index(['source_vendor_id', 'target_vendor_id'], 'idx_rq_pair');
            $table->index(['retrieval_mode'],                        'idx_rq_mode');
            $table->index(['results_count'],                         'idx_rq_results');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rag_queries');
    }
};
