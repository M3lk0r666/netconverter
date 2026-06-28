<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Base de migraciones validadas (reemplaza reference_configs).
 *
 * Diferencias clave vs. reference_configs:
 *   - Normalizada con vendor_id (FK real, no slug string)
 *   - Almacena el modelo intermedio (NetworkDevice JSON)
 *   - Almacena features detectadas por el parser
 *   - Incluye score y reporte de validación post-conversión
 *
 * Uso en RAG:
 *   El motor RAG busca examples por source_vendor + target_vendor + features_detected
 *   para inyectar pares (source_config, target_config) validados al prompt.
 *
 * @deprecated reference_configs — se migrarán aquí en Sprint 2.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('migration_examples', static function (Blueprint $table): void {
            $table->id();

            $table->foreignId('source_vendor_id')
                  ->constrained('vendors')
                  ->comment('Vendor de la configuración origen');

            $table->foreignId('target_vendor_id')
                  ->constrained('vendors')
                  ->comment('Vendor de la configuración destino validada');

            $table->string('name', 150)->comment('Nombre descriptivo del ejemplo');

            $table->enum('equipment_type', ['access', 'distribution', 'core', 'border', 'stack'])
                  ->default('access');

            // Configuraciones originales
            $table->longText('source_config');
            $table->longText('target_config');

            // Modelo neutro extraído por el parser (Fase 1 y 2)
            $table->json('intermediate_model')->nullable()
                  ->comment('NetworkDevice serializado como JSON');

            // Features detectadas — usadas por el RAG para similitud
            $table->json('features_detected')->nullable()
                  ->comment('Array de slugs: ["vlan","lacp","stp-rstp"]');

            // Resultado de la validación automática (Fase 7)
            $table->unsignedTinyInteger('validation_score')->nullable()
                  ->comment('Porcentaje de completitud 0-100');

            $table->json('validation_report')->nullable()
                  ->comment('Detalle de VLANs faltantes, interfaces, etc.');

            $table->text('notes')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();

            // Índice principal para búsquedas RAG
            $table->index(
                ['source_vendor_id', 'target_vendor_id', 'equipment_type', 'active'],
                'idx_me_rag'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('migration_examples');
    }
};
