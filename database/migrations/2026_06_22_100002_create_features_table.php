<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Catálogo de funcionalidades de red (vendor-agnostic).
 * Representa INTENCIONES, no comandos.
 * Ejemplo: 'vlan', 'lacp', 'ospf', 'stp-mstp'
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('features', static function (Blueprint $table): void {
            $table->id();

            // Slug técnico usado en el modelo intermedio y en el parser
            $table->string('slug', 50)->unique()
                  ->comment('Identificador técnico: vlan, lacp, stp-rstp, ospf');

            $table->string('name', 100)->comment('Nombre legible: VLANs, LACP / Link Aggregation');

            // Capa/categoría funcional para filtrar features relevantes
            $table->enum('category', ['l2', 'l3', 'security', 'management', 'qos'])
                  ->comment('Capa funcional de la feature');

            $table->text('description')->nullable();

            $table->boolean('active')->default(true);
            $table->timestamps();

            $table->index(['category', 'active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('features');
    }
};
