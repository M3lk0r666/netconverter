<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Equivalencias funcionales entre fabricantes.
 * Documenta CÓMO se mapea una feature de un vendor origen a uno destino.
 *
 * Tipos de mapeo:
 *   direct      → La feature existe igual en destino (VLAN, SNMP, NTP)
 *   adapted     → Existe pero con diferencias (HSRP → VRRP, ajustar timers)
 *   manual      → Requiere intervención del ingeniero (VRF complejo, MPLS)
 *   unsupported → El vendor destino no soporta la feature
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('feature_equivalences', static function (Blueprint $table): void {
            $table->id();

            $table->foreignId('feature_id')
                  ->constrained('features')
                  ->cascadeOnDelete();

            $table->foreignId('source_vendor_id')
                  ->constrained('vendors')
                  ->cascadeOnDelete();

            $table->foreignId('target_vendor_id')
                  ->constrained('vendors')
                  ->cascadeOnDelete();

            // Tipo de equivalencia — determina el flujo de conversión
            $table->enum('mapping_type', ['direct', 'adapted', 'manual', 'unsupported'])
                  ->default('direct');

            // Qué debe tenerse en cuenta al convertir esta feature
            $table->text('conversion_notes')->nullable()
                  ->comment('Instrucciones para el LLM sobre cómo adaptar');

            // Limitaciones o pérdida de funcionalidad en destino
            $table->text('limitations')->nullable();

            $table->boolean('active')->default(true);
            $table->timestamps();

            // Una sola equivalencia por combinación feature+source+target
            $table->unique(
                ['feature_id', 'source_vendor_id', 'target_vendor_id'],
                'uq_feature_equivalence'
            );
            $table->index(['source_vendor_id', 'target_vendor_id', 'active'], 'idx_feq_lookup');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('feature_equivalences');
    }
};
