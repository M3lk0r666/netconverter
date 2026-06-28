<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Soporte de cada feature por vendor.
 * Documenta qué puede hacer cada fabricante y sus limitaciones conocidas.
 * Crítico para el validador (Fase 7) y para alertas de conversión.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vendor_features', static function (Blueprint $table): void {
            $table->id();

            $table->foreignId('vendor_id')
                  ->constrained('vendors')
                  ->cascadeOnDelete();

            $table->foreignId('feature_id')
                  ->constrained('features')
                  ->cascadeOnDelete();

            // Si el vendor soporta la feature (false = incompatible)
            $table->boolean('supported')->default(true);

            // Limitaciones conocidas: "EXOS no hace port-security por MAC estática"
            $table->text('limitations')->nullable();

            // Notas de implementación para el LLM y el validador
            $table->text('notes')->nullable();

            $table->timestamps();

            // Un vendor tiene un único registro por feature
            $table->unique(['vendor_id', 'feature_id'], 'uq_vendor_feature');
            $table->index(['vendor_id', 'supported']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vendor_features');
    }
};
