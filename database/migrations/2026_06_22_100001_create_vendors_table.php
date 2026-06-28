<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tabla de fabricantes/SO soportados.
 * Cada vendor tiene un slug único que se usa como clave
 * en toda la arquitectura (parsers, equivalencias, comandos).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vendors', static function (Blueprint $table): void {
            $table->id();

            // Identificador técnico único: 'cisco-ios', 'extreme-exos', 'huawei-vrp'
            $table->string('slug', 30)->unique()->comment('Identificador técnico único');

            $table->string('name', 100)->comment('Nombre legible: Cisco IOS / IOS-XE');

            // Familia de SO para agrupar versiones similares
            $table->string('os_family', 30)->nullable()
                  ->comment('ios | nxos | exos | vrp | oscx | junos');

            // Patrones regex (JSON) para detectar este vendor en el texto de configuración
            $table->json('detection_patterns')->nullable()
                  ->comment('Array de regex para autodetección del fabricante');

            $table->boolean('active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vendors');
    }
};
