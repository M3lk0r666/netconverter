<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Restricciones y limitaciones de conversión entre fabricantes.
 *
 * Documenta casos donde la conversión NO es directa, no es posible
 * o requiere intervención manual.
 *
 * Tipos de restricción:
 *   unsupported          → El vendor destino no soporta esta feature
 *   partial              → Soportada pero con pérdida de funcionalidad
 *   syntax_diff          → Mismo resultado, diferente sintaxis/modelo
 *   requires_workaround  → Necesita configuración alternativa
 *   deprecated           → Feature obsoleta en origen/destino
 *   license_required     → El destino requiere licencia adicional
 *
 * Severidades:
 *   critical → La migración fallará o el equipo no funcionará sin atención
 *   warning  → El equipo funcionará pero con diferencias importantes
 *   info     → Diferencia menor, principalmente de documentación
 *
 * Estrategia de actualización:
 *   - Cuando una versión de OS destino resuelve una restricción:
 *     actualizar min_resolved_version en lugar de eliminar la fila.
 *   - Si una nueva versión introduce una restricción nueva: agregar fila.
 *   - Audit trail via knowledge_changelog.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('conversion_restrictions', static function (Blueprint $table): void {
            $table->id();

            // Feature afectada (null = restricción a nivel de vendor, no feature específica)
            $table->foreignId('feature_id')
                  ->nullable()
                  ->constrained('features')
                  ->nullOnDelete();

            $table->foreignId('source_vendor_id')
                  ->constrained('vendors')
                  ->cascadeOnDelete();

            $table->foreignId('target_vendor_id')
                  ->constrained('vendors')
                  ->cascadeOnDelete();

            $table->enum('restriction_type', [
                'unsupported',
                'partial',
                'syntax_diff',
                'requires_workaround',
                'deprecated',
                'license_required',
            ])->default('partial');

            $table->string('title', 200)
                  ->comment('Título corto descriptivo de la restricción');

            $table->text('description')
                  ->comment('Descripción detallada: qué falla y por qué');

            $table->text('workaround')->nullable()
                  ->comment('Alternativa recomendada o pasos de mitigación');

            $table->enum('severity', ['critical', 'warning', 'info'])
                  ->default('warning');

            // Versión del OS destino desde la cual se resuelve esta restricción
            // NULL = no resuelta en ninguna versión conocida
            $table->string('min_resolved_version', 20)->nullable()
                  ->comment('Versión de OS destino desde la cual esta restricción ya no aplica');

            // Versión de OS origen afectada (null = todas las versiones)
            $table->string('affects_source_version', 20)->nullable();

            $table->boolean('active')->default(true);
            $table->timestamps();

            $table->index(['source_vendor_id', 'target_vendor_id', 'active'],    'idx_crst_pair');
            $table->index(['feature_id', 'source_vendor_id', 'target_vendor_id'], 'idx_crst_feature');
            $table->index(['severity', 'active'],                                  'idx_crst_severity');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('conversion_restrictions');
    }
};
