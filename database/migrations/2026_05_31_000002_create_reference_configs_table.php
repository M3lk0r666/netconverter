<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reference_configs', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->comment('Nombre descriptivo del ejemplo, ej: SW-ACCESS-CISCO-TIPICO');
            $table->string('vendor', 20)->comment('cisco, cisco-nxos, huawei, extreme, hp');
            $table->string('role', 30)->comment('access, core, distribution, stack, collapsed-core');
            $table->longText('source_config')->comment('Configuración original del equipo origen');
            $table->longText('target_config')->comment('Configuración EXOS destino validada manualmente');
            $table->text('notes')->nullable()->comment('Notas del ingeniero sobre esta conversión de referencia');
            $table->boolean('active')->default(true)->comment('Si false, no se usa en el contexto RAG');
            $table->timestamps();

            $table->index(['vendor', 'role', 'active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reference_configs');
    }
};
