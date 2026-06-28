<?php

declare(strict_types=1);

namespace App\Observers;

use App\Models\Conversion;
use App\Services\RagService;
use Illuminate\Support\Facades\Log;

/**
 * Observer de Conversion.
 *
 * Responde al evento: validated cambia a true.
 * Acción: indexar automáticamente la conversión en el corpus RAG.
 *
 * Esto garantiza que el corpus RAG se actualiza en tiempo real
 * sin necesidad de ejecutar rag:index manualmente cada vez que
 * un ingeniero aprueba una conversión.
 *
 * Registro en AppServiceProvider::boot():
 *   Conversion::observe(ConversionObserver::class);
 */
class ConversionObserver
{
    public function __construct(
        private readonly RagService $rag
    ) {}

    /**
     * Se ejecuta DESPUÉS de actualizar un Conversion.
     * Detecta si validated pasó de false a true.
     */
    public function updated(Conversion $conversion): void
    {
        // Solo actuar cuando validated se activa por primera vez
        if (! $conversion->wasChanged('validated')) return;
        if (! $conversion->validated) return;

        // Verificar que hay config de resultado para indexar
        if (empty($conversion->result_config)) return;

        try {
            $doc = $this->rag->indexFromConversion($conversion);

            if ($doc) {
                Log::info('ConversionObserver: conversión indexada en RAG', [
                    'conversion_id' => $conversion->id,
                    'rag_doc_id'    => $doc->id,
                    'embedding_model' => $doc->embedding_model,
                ]);
            }
        } catch (\Throwable $e) {
            // El auto-indexing nunca debe romper el flujo principal
            Log::error('ConversionObserver: error al indexar conversión', [
                'conversion_id' => $conversion->id,
                'error'         => $e->getMessage(),
            ]);
        }
    }
}
