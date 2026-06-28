<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Changelog del diccionario de conocimiento.
 *
 * Estrategia de versioning y trazabilidad:
 *
 *   Toda modificación a las tablas del diccionario (vendor_commands,
 *   feature_equivalences, conversion_rules, conversion_restrictions)
 *   debe registrar una fila aquí ANTES de realizar el cambio.
 *
 *   Esto permite:
 *     - Auditar quién y cuándo modificó una regla.
 *     - Revertir cambios recuperando previous_data.
 *     - Generar reportes de evolución del conocimiento.
 *     - Detectar regresiones en calidad de conversión.
 *
 *   El campo knowledge_version es un semver simple del catálogo:
 *     - PATCH: corrección de typo o ejemplo
 *     - MINOR: nueva regla o restricción para feature existente
 *     - MAJOR: nuevo fabricante o reestructura del modelo
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('knowledge_changelog', static function (Blueprint $table): void {
            $table->id();

            // Tabla afectada
            $table->enum('entity_type', [
                'vendor_command',
                'feature_equivalence',
                'conversion_rule',
                'conversion_restriction',
                'vendor_os_version',
                'migration_example',
            ]);

            // ID del registro modificado en su tabla
            $table->unsignedBigInteger('entity_id');

            // Acción realizada
            $table->enum('action', ['create', 'update', 'deprecate', 'delete']);

            // Versión del catálogo de conocimiento después de este cambio
            $table->string('knowledge_version', 20)->default('1.0.0')
                  ->comment('Semver del catálogo: MAJOR.MINOR.PATCH');

            // Quién realizó el cambio
            $table->string('changed_by', 100)->nullable()
                  ->comment('Email o nombre del ingeniero que realizó el cambio');

            // Descripción del motivo del cambio
            $table->text('change_notes')->nullable();

            // Snapshot del estado ANTERIOR (para permitir rollback)
            $table->json('previous_data')->nullable()
                  ->comment('Estado del registro ANTES del cambio (null en creates)');

            // Solo created_at — este log es inmutable
            $table->timestamp('created_at')->useCurrent();

            $table->index(['entity_type', 'entity_id'],       'idx_kc_entity');
            $table->index(['knowledge_version'],               'idx_kc_version');
            $table->index(['changed_by', 'created_at'],       'idx_kc_author');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('knowledge_changelog');
    }
};
