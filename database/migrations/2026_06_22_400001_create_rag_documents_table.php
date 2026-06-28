<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Corpus unificado del sistema RAG.
 *
 * ┌─────────────────────────────────────────────────────────────────────┐
 * │  ARQUITECTURA RAG – MODELO DE DATOS                                 │
 * │                                                                     │
 * │  Fuentes de datos → rag_documents (índice unificado)                │
 * │                                                                     │
 * │  reference_configs  ──┐                                             │
 * │  conversions          ├──► rag_documents ──► EmbeddingService       │
 * │  migration_examples   │         │                    │              │
 * │  (manual/ad-hoc)   ──┘         │             [embedding JSON]       │
 * │                                │                    │              │
 * │                                └──► RagService ◄────┘              │
 * │                                          │                         │
 * │                                          ▼                         │
 * │                                 cosine_similarity()                │
 * │                                          │                         │
 * │                                          ▼                         │
 * │                                   Top-K documentos                 │
 * │                                          │                         │
 * │                                          ▼                         │
 * │                                  buildRagContext()                  │
 * │                                          │                         │
 * │                                          ▼                         │
 * │                                  Prompt del LLM                    │
 * └─────────────────────────────────────────────────────────────────────┘
 *
 * Estrategia de embeddings:
 *   ONLINE  → Ollama (/api/embeddings) con modelo nomic-embed-text (768 dim)
 *   OFFLINE → Vector multi-hot de features de red (20 dim, sin API)
 *
 * Estrategia de recuperación:
 *   1. Pre-filtro: source_vendor_id + target_vendor_id + active + validated
 *   2. Pre-filtro opcional: equipment_type, role
 *   3. Cosine similarity sobre embeddings (PHP, in-memory)
 *   4. Fallback si no hay embeddings: MySQL FULLTEXT en summary_text
 *   5. Devolver Top-K (default: 3)
 *
 * Estrategia de actualización:
 *   - Auto-index: ConversionObserver indexa cuando validated se activa.
 *   - Batch: `php artisan rag:index` regenera todo el corpus.
 *   - Re-embed: Cambiar embedding_model y ejecutar `rag:index --force`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rag_documents', static function (Blueprint $table): void {
            $table->id();

            // ── Origen del documento ───────────────────────────────
            $table->enum('source_type', [
                'reference_config',     // App\Models\ReferenceConfig
                'conversion',           // App\Models\Conversion (validated)
                'migration_example',    // App\Models\MigrationExample (Sprint 1)
                'manual',               // Ingresado directamente en rag_documents
            ])->default('manual');

            // ID en la tabla de origen (null si es manual)
            $table->unsignedBigInteger('source_id')->nullable()
                  ->comment('ID en la tabla fuente (reference_configs, conversions, etc.)');

            // ── Par de vendors ─────────────────────────────────────
            $table->foreignId('source_vendor_id')
                  ->constrained('vendors')
                  ->cascadeOnDelete();

            $table->foreignId('target_vendor_id')
                  ->constrained('vendors')
                  ->cascadeOnDelete();

            // ── Metadatos del documento ────────────────────────────
            $table->string('title', 200)
                  ->comment('Nombre descriptivo: ej. SW-ACCESS-01 Cisco→EXOS validado');

            $table->string('equipment_type', 30)->nullable()
                  ->comment('standalone, stack, distribution, core, datacenter');

            $table->string('role', 30)->nullable()
                  ->comment('access, distribution, core, collapsed-core');

            // Features presentes en este documento (slugs)
            // Usadas para pre-filtrado y generación del fallback feature-vector
            $table->json('feature_tags')->nullable()
                  ->comment('["vlan","lacp","stp","ospf"] — slugs de features detectadas');

            // ── Texto para embedding ───────────────────────────────
            // Resumen semántico generado desde el modelo intermedio o la config.
            // Es el texto que se envía al modelo de embedding — NO el config completo.
            $table->text('summary_text')
                  ->comment('Resumen semántico: vendor, role, features, VLANs, protocolos. Input del embedding.');

            // Extractos de config (primeros N chars, para mostrar en la UI RAG)
            $table->text('source_config_excerpt')->nullable();
            $table->text('target_config_excerpt')->nullable();
            $table->text('conversion_notes')->nullable();

            // ── Embedding vectorial ────────────────────────────────
            // Almacenado como JSON float array.
            // Dimensiones dependen del modelo:
            //   nomic-embed-text:   768 dim
            //   mxbai-embed-large: 1024 dim
            //   feature-vector:      20 dim (fallback offline)
            $table->json('embedding')->nullable()
                  ->comment('Vector float[] — dimensión según embedding_model');

            $table->string('embedding_model', 100)->nullable()
                  ->comment('Modelo usado: nomic-embed-text, mxbai-embed-large, feature-vector-v1');

            $table->unsignedSmallInteger('embedding_dim')->nullable()
                  ->comment('Dimensionalidad del vector (768, 1024, 20...)');

            $table->timestamp('embedding_updated_at')->nullable()
                  ->comment('Cuándo se generó el embedding actual');

            // ── Calidad y estado ───────────────────────────────────
            // quality_score: calificación manual del ingeniero (1=malo, 5=perfecto)
            $table->unsignedTinyInteger('quality_score')->default(3)
                  ->comment('1-5: puntuación de calidad de este ejemplo de migración');

            $table->boolean('validated')->default(false)
                  ->comment('true si un ingeniero revisó y aprobó esta conversión');

            $table->boolean('active')->default(true);
            $table->timestamps();

            // ── Índices ───────────────────────────────────────────
            $table->index(['source_vendor_id', 'target_vendor_id', 'active', 'validated'],
                          'idx_rag_pair_active');
            $table->index(['source_type', 'source_id'],   'idx_rag_source');
            $table->index(['equipment_type', 'role'],      'idx_rag_equipment');
            $table->index(['embedding_model'],             'idx_rag_model');

            // Índice FULLTEXT para el fallback de búsqueda por palabras clave
            $table->fullText(['summary_text', 'title'],   'ft_rag_search');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rag_documents');
    }
};
