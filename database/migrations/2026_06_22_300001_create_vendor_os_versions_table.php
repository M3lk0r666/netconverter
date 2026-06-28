<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Versiones de OS por fabricante.
 *
 * Permite al DictionaryService filtrar reglas y restricciones
 * por versión específica del equipo origen/destino.
 *
 * Estrategia de versioning:
 *   - Cada versión de OS catalogada puede tener feature_notes JSON
 *     que documenta cambios de sintaxis o comportamiento respecto a la anterior.
 *   - is_lts marca versiones de soporte extendido (prioridad para destino).
 *   - end_of_support permite advertir al usuario sobre versiones EOL.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vendor_os_versions', static function (Blueprint $table): void {
            $table->id();

            $table->foreignId('vendor_id')
                  ->constrained('vendors')
                  ->cascadeOnDelete();

            // String completo tal como aparece en `show version`: "15.2(4)E9", "32.2.1.5"
            $table->string('version_string', 40);

            // Componentes para comparación numérica
            $table->unsignedTinyInteger('version_major')->default(0);
            $table->unsignedTinyInteger('version_minor')->default(0);
            $table->string('version_patch', 20)->nullable();  // "4E9", "1.5", "(4)"

            $table->date('release_date')->nullable();
            $table->date('end_of_support')->nullable();

            // Notas de cambios en esta versión que afectan conversión
            // Estructura: {"added": ["feature_slug"], "changed": ["syntax_note"], "removed": [...]}
            $table->json('feature_notes')->nullable();

            $table->boolean('is_lts')->default(false)
                  ->comment('Long-Term Support — versión recomendada como destino');

            $table->boolean('active')->default(true);
            $table->timestamps();

            $table->unique(['vendor_id', 'version_string']);
            $table->index(['vendor_id', 'active'], 'idx_vov_vendor_active');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vendor_os_versions');
    }
};
