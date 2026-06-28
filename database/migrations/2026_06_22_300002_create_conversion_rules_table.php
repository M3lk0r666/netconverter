<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Reglas de conversión entre fabricantes.
 *
 * Almacena la LÓGICA DE TRANSFORMACIÓN por funcionalidad,
 * no comandos sueltos. Cada regla documenta:
 *
 *   1. Qué intención funcional se está convirtiendo (feature_id).
 *   2. Cómo se describe esa funcionalidad en el origen.
 *   3. Cuál es la plantilla de configuración en el destino.
 *   4. Bajo qué condiciones aplica esta regla.
 *   5. Restricciones de versión (min/max en origen y destino).
 *
 * Principio: una regla describe FUNCIONALIDAD → EQUIVALENTE,
 * no "comando A" → "comando B".
 *
 * Estrategia de prioridad:
 *   - priority 10-30: reglas específicas (override de versión, edge case)
 *   - priority 50:    reglas genéricas (la mayoría)
 *   - priority 80-99: reglas de fallback (cuando no hay equivalente directo)
 *
 * Estrategia de actualización:
 *   - Nuevas versiones de OS: agregar filas con min/max_target_version acotados.
 *   - Cambios de sintaxis: desactivar la regla antigua (active=0) y crear nueva.
 *   - Todos los cambios se rastrean en knowledge_changelog.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('conversion_rules', static function (Blueprint $table): void {
            $table->id();

            $table->foreignId('source_vendor_id')
                  ->constrained('vendors')
                  ->cascadeOnDelete();

            $table->foreignId('target_vendor_id')
                  ->constrained('vendors')
                  ->cascadeOnDelete();

            // Opcional: agrupar la regla por feature para filtrado
            $table->foreignId('feature_id')
                  ->nullable()
                  ->constrained('features')
                  ->nullOnDelete();

            // Nombre descriptivo de la regla (único por par de vendors)
            $table->string('rule_name', 150);

            // Prioridad de aplicación (menor = mayor prioridad)
            $table->unsignedTinyInteger('priority')->default(50);

            // Descripción de CUÁNDO aplica esta regla
            $table->text('condition_notes')->nullable()
                  ->comment('Descripción de la condición bajo la que aplica esta regla');

            // Descripción funcional del origen (qué configura en el vendor fuente)
            $table->text('source_description')
                  ->comment('Describe la intención funcional en el vendor origen');

            // Plantilla de configuración en el destino
            // Usa variables entre llaves: {vlan_name}, {port}, {ip}
            $table->text('target_template')
                  ->comment('Plantilla de configuración para el vendor destino. Variables: {vlan_name}, {port}, etc.');

            // Notas adicionales para el LLM sobre esta conversión
            $table->text('target_notes')->nullable()
                  ->comment('Advertencias, diferencias y puntos a verificar en el destino');

            // Restricciones de versión de OS
            $table->string('min_source_version', 20)->nullable();
            $table->string('max_source_version', 20)->nullable();
            $table->string('min_target_version', 20)->nullable();
            $table->string('max_target_version', 20)->nullable();

            $table->boolean('active')->default(true);
            $table->timestamps();

            $table->index(['source_vendor_id', 'target_vendor_id', 'active'],  'idx_cr_pair_active');
            $table->index(['feature_id', 'source_vendor_id', 'target_vendor_id'], 'idx_cr_feature_pair');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('conversion_rules');
    }
};
