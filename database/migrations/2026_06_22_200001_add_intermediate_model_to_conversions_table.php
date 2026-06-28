<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Agrega el modelo intermedio (NetworkDevice JSON) a la tabla de conversiones.
 * Permite almacenar el resultado del parser para:
 *   - Auditar qué detectó el sistema
 *   - Alimentar el validador post-conversión (Sprint 4)
 *   - Mejorar búsquedas RAG futuras
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('conversions', static function (Blueprint $table): void {
            // Modelo intermedio parseado (NetworkDevice serializado)
            $table->json('intermediate_model')
                  ->nullable()
                  ->after('notes')
                  ->comment('NetworkDevice JSON generado por el parser antes de enviar al LLM');

            // Features detectadas por el parser (para RAG y validación)
            $table->json('features_detected')
                  ->nullable()
                  ->after('intermediate_model')
                  ->comment('Array de feature slugs detectados: ["vlan","lacp","stp-rstp"]');

            // Vendor slug normalizado (compatible con nueva tabla vendors)
            $table->string('vendor_slug', 30)
                  ->nullable()
                  ->after('vendor')
                  ->comment('Slug normalizado del vendor detectado: cisco-ios, extreme-exos, etc.');
        });
    }

    public function down(): void
    {
        Schema::table('conversions', static function (Blueprint $table): void {
            $table->dropColumn(['intermediate_model', 'features_detected', 'vendor_slug']);
        });
    }
};
