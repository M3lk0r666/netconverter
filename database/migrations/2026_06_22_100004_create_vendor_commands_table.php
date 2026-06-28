<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sintaxis exacta de comandos por vendor y feature.
 * Reemplaza command_entries con un modelo normalizado.
 *
 * Principio: almacenar SINTAXIS, no lógica.
 * La lógica de CUÁNDO usar cada comando vive en el DictionaryService.
 *
 * @deprecated command_entries — se migran aquí y se marcan como obsoletas.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vendor_commands', static function (Blueprint $table): void {
            $table->id();

            $table->foreignId('vendor_id')
                  ->constrained('vendors')
                  ->cascadeOnDelete();

            $table->foreignId('feature_id')
                  ->constrained('features')
                  ->cascadeOnDelete();

            // Descripción de la intención: "Crear VLAN con nombre y VID"
            $table->string('intent', 200)
                  ->comment('Qué hace este comando en lenguaje natural');

            // Sintaxis con placeholders: "create vlan <NAME> tag <VID>"
            $table->text('syntax')
                  ->comment('Sintaxis exacta con <PLACEHOLDER> para valores variables');

            // Ejemplo concreto para el LLM: "create vlan USERS tag 10"
            $table->text('example')->nullable();

            // Rango de versiones donde aplica (null = todas)
            $table->string('version_min', 20)->nullable();
            $table->string('version_max', 20)->nullable();

            // Advertencias, dependencias, casos especiales
            $table->text('notes')->nullable();

            $table->boolean('active')->default(true);
            $table->timestamps();

            $table->index(['vendor_id', 'feature_id', 'active'], 'idx_vc_lookup');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vendor_commands');
    }
};
