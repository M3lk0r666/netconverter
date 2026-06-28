<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('generated_configs', function (Blueprint $table) {
            $table->id();

            // Identificación
            $table->string('name');                          // Nombre descriptivo del proyecto
            $table->string('target_vendor')->default('extreme-exos');

            // Datos del formulario (fuente de verdad extensible)
            $table->json('form_data');

            // Resultado generado
            $table->longText('result_config')->nullable();
            $table->text('notes')->nullable();

            // Auditoría
            $table->json('audit_report')->nullable();
            $table->longText('audit_text')->nullable();
            $table->timestamp('audited_at')->nullable();

            // Validación / aprobación RAG
            $table->boolean('validated')->default(false);
            $table->text('validation_notes')->nullable();

            // Metadatos del proveedor LLM
            $table->string('provider_used')->nullable();
            $table->string('model_used')->nullable();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('generated_configs');
    }
};
