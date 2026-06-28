<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Conversion;
use App\Models\MigrationExample;
use App\Models\RagDocument;
use App\Models\ReferenceConfig;
use App\Services\EmbeddingService;
use App\Services\RagService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Comando de indexación del corpus RAG.
 *
 * USO:
 *   php artisan rag:index             — Indexa solo documentos sin embedding
 *   php artisan rag:index --force     — Re-genera todos los embeddings
 *   php artisan rag:index --sync      — Sincroniza fuentes primarias → rag_documents
 *   php artisan rag:index --stats     — Solo muestra estadísticas del corpus
 *   php artisan rag:index --vendor=cisco-ios --target=extreme-exos
 *
 * FLUJO --sync:
 *   1. Lee todos los ReferenceConfig activos
 *   2. Lee todas las Conversions con validated=true
 *   3. Lee todos los MigrationExample activos
 *   4. Crea/actualiza RagDocument para cada uno
 *   5. Genera embeddings para los nuevos documentos
 *
 * FLUJO normal (sin --sync):
 *   Solo genera embeddings para RagDocuments existentes que no tienen embedding.
 */
class RagIndexCommand extends Command
{
    protected $signature = 'rag:index
                            {--sync     : Sincronizar fuentes primarias antes de indexar}
                            {--force    : Re-generar todos los embeddings (incluso existentes)}
                            {--stats    : Solo mostrar estadísticas del corpus}
                            {--vendor=  : Filtrar por vendor origen (slug)}
                            {--target=  : Filtrar por vendor destino (slug)}
                            {--dry-run  : Simular sin guardar nada}';

    protected $description = 'Indexa el corpus RAG generando embeddings para todos los documentos';

    public function handle(RagService $rag, EmbeddingService $embedder): int
    {
        if ($this->option('stats')) {
            return $this->showStats();
        }

        $this->info('═══════════════════════════════════════════');
        $this->info('  NetConverter — Indexación del Corpus RAG  ');
        $this->info('═══════════════════════════════════════════');
        $this->newLine();

        // Mostrar modo de embedding
        $model = $embedder->activeModel();
        $dim   = $embedder->activeDim();
        $this->line("  Modelo de embedding: <comment>{$model}</comment> ({$dim} dimensiones)");

        if ($model === 'feature-vector-v1') {
            $this->warn("  ⚠ Ollama no disponible — usando fallback feature-vector");
            $this->line("    Para embeddings semánticos: instalar nomic-embed-text en Ollama");
            $this->line("    ollama pull nomic-embed-text");
        }

        $this->newLine();

        // ── FASE 1: Sincronizar fuentes primarias ─────────────────
        if ($this->option('sync')) {
            $this->syncFromSources();
        }

        // ── FASE 2: Generar embeddings ────────────────────────────
        $this->info('Generando embeddings...');

        $query = RagDocument::active();

        if (! $this->option('force')) {
            $query->whereNull('embedding');
        }

        if ($this->option('vendor')) {
            $query->whereHas('sourceVendor', fn ($q) => $q->where('slug', $this->option('vendor')));
        }

        if ($this->option('target')) {
            $query->whereHas('targetVendor', fn ($q) => $q->where('slug', $this->option('target')));
        }

        $total   = $query->count();
        $indexed = 0;
        $errors  = 0;

        if ($total === 0) {
            $this->info('No hay documentos pendientes de indexar.');
            $this->showStats();
            return self::SUCCESS;
        }

        $bar = $this->output->createProgressBar($total);
        $bar->setFormat(' %current%/%max% [%bar%] %percent:3s%% — %message%');
        $bar->start();

        $isDryRun = $this->option('dry-run');

        $query->chunk(25, function ($docs) use (&$indexed, &$errors, $bar, $rag, $isDryRun) {
            foreach ($docs as $doc) {
                $bar->setMessage($doc->title);
                try {
                    if (! $isDryRun) {
                        $rag->indexDocument($doc);
                    }
                    $indexed++;
                } catch (\Throwable $e) {
                    $errors++;
                    $this->newLine();
                    $this->warn("  Error en doc #{$doc->id}: " . $e->getMessage());
                }
                $bar->advance();
            }
        });

        $bar->finish();
        $this->newLine(2);

        // ── Resumen ───────────────────────────────────────────────
        $this->info("✅ Indexados: <comment>{$indexed}</comment>");

        if ($errors > 0) {
            $this->warn("⚠  Errores:   {$errors}");
        }

        if ($isDryRun) {
            $this->warn('  (DRY-RUN — no se guardó nada)');
        }

        $this->newLine();
        $this->showStats();

        return self::SUCCESS;
    }

    /**
     * Sincroniza desde las fuentes primarias a rag_documents.
     * Crea/actualiza RagDocument para cada fuente.
     */
    private function syncFromSources(): void
    {
        $this->info('Sincronizando fuentes primarias...');
        $isDryRun = $this->option('dry-run');

        // 1. ReferenceConfigs
        $refs = ReferenceConfig::where('active', true)->get();
        $this->line("  ReferenceConfigs activas: <comment>{$refs->count()}</comment>");
        foreach ($refs as $ref) {
            try {
                if (! $isDryRun) {
                    RagDocument::fromReferenceConfig($ref);
                }
            } catch (\Throwable $e) {
                $this->warn("  Error sync ReferenceConfig #{$ref->id}: " . $e->getMessage());
            }
        }

        // 2. Conversiones validadas
        $convs = Conversion::where('validated', true)
            ->whereNotNull('result_config')
            ->get();
        $this->line("  Conversiones validadas:   <comment>{$convs->count()}</comment>");
        foreach ($convs as $conv) {
            try {
                if (! $isDryRun) {
                    RagDocument::fromConversion($conv);
                }
            } catch (\Throwable $e) {
                $this->warn("  Error sync Conversion #{$conv->id}: " . $e->getMessage());
            }
        }

        // 3. MigrationExamples
        if (class_exists(MigrationExample::class)) {
            $examples = MigrationExample::where('active', true)->get();
            $this->line("  MigrationExamples:        <comment>{$examples->count()}</comment>");
            foreach ($examples as $ex) {
                try {
                    if (! $isDryRun) {
                        $this->syncMigrationExample($ex);
                    }
                } catch (\Throwable $e) {
                    $this->warn("  Error sync MigrationExample #{$ex->id}: " . $e->getMessage());
                }
            }
        }

        $this->newLine();
    }

    /**
     * Sincroniza un MigrationExample al corpus RAG.
     */
    private function syncMigrationExample(MigrationExample $ex): void
    {
        $summary = EmbeddingService::buildSummaryText([
            'source_vendor' => $ex->sourceVendor?->slug ?? '?',
            'target_vendor' => $ex->targetVendor?->slug ?? '?',
            'features'      => $ex->feature ? [$ex->feature->slug] : [],
            'config_excerpt' => RagDocument::makeExcerpt($ex->source_config ?? '', 15, 300),
        ]);

        RagDocument::updateOrCreate(
            ['source_type' => RagDocument::SOURCE_MIGRATION_EXAMPLE, 'source_id' => $ex->id],
            [
                'source_vendor_id'      => $ex->source_vendor_id,
                'target_vendor_id'      => $ex->target_vendor_id,
                'title'                 => "MigrationExample #{$ex->id}",
                'feature_tags'          => $ex->feature ? [$ex->feature->slug] : [],
                'summary_text'          => $summary,
                'source_config_excerpt' => RagDocument::makeExcerpt($ex->source_config ?? ''),
                'target_config_excerpt' => RagDocument::makeExcerpt($ex->target_config ?? ''),
                'quality_score'         => 3,
                'validated'             => true,
                'active'                => true,
            ]
        );
    }

    /**
     * Muestra estadísticas del corpus RAG.
     */
    private function showStats(): int
    {
        $this->info('─── Estadísticas del Corpus RAG ─────────────');

        $total      = RagDocument::count();
        $active     = RagDocument::where('active', true)->count();
        $validated  = RagDocument::where('validated', true)->count();
        $withEmbed  = RagDocument::whereNotNull('embedding')->count();
        $noEmbed    = $active - $withEmbed;

        $bySource = RagDocument::select('source_type', DB::raw('count(*) as cnt'))
            ->groupBy('source_type')
            ->pluck('cnt', 'source_type')
            ->toArray();

        $byModel = RagDocument::whereNotNull('embedding_model')
            ->select('embedding_model', DB::raw('count(*) as cnt'))
            ->groupBy('embedding_model')
            ->pluck('cnt', 'embedding_model')
            ->toArray();

        $this->table(
            ['Métrica', 'Valor'],
            [
                ['Total documentos',       $total],
                ['Activos',                $active],
                ['Validados',              $validated],
                ['Con embedding',          $withEmbed],
                ['Sin embedding (pendientes)', $noEmbed],
            ]
        );

        if (! empty($bySource)) {
            $this->newLine();
            $this->line('<comment>Por tipo de fuente:</comment>');
            foreach ($bySource as $type => $cnt) {
                $this->line("  {$type}: {$cnt}");
            }
        }

        if (! empty($byModel)) {
            $this->newLine();
            $this->line('<comment>Por modelo de embedding:</comment>');
            foreach ($byModel as $model => $cnt) {
                $this->line("  {$model}: {$cnt}");
            }
        }

        // Consultas RAG (últimas 24h)
        $recentQueries = \App\Models\RagQuery::where('created_at', '>=', now()->subDay())->count();
        $avgScore      = \App\Models\RagQuery::whereNotNull('result_scores')
            ->where('results_count', '>', 0)
            ->where('created_at', '>=', now()->subDay())
            ->get()
            ->avg(fn ($q) => $q->avgScore());

        $this->newLine();
        $this->line('<comment>Actividad RAG (últimas 24h):</comment>');
        $this->line("  Consultas:    {$recentQueries}");
        $this->line("  Score promedio: " . ($avgScore ? round($avgScore * 100, 1) . '%' : 'n/a'));

        return self::SUCCESS;
    }
}
