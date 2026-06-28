<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('command_entries', function (Blueprint $table) {
            $table->id();
            $table->string('vendor_target', 30)->default('exos')->comment('Fabricante destino: exos, nxos, ios, huawei, hp');
            $table->string('category', 50)->comment('Categoría funcional: vlans, stp, lacp, routing_l3, etc.');
            $table->string('intent', 150)->comment('Descripción de lo que hace este comando');
            $table->text('command')->comment('Sintaxis exacta con placeholders como <VLAN_ID>, <NAME>');
            $table->text('notes')->nullable()->comment('Advertencias, dependencias o ejemplos adicionales');
            $table->boolean('active')->default(true);
            $table->timestamps();

            $table->index(['vendor_target', 'category', 'active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('command_entries');
    }
};
