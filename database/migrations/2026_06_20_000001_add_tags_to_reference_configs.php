<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reference_configs', function (Blueprint $table) {
            // Tipo de equipo: standalone, stack, distribution, core, border
            $table->string('equipment_type', 30)->default('standalone')->after('role');
            // Tags JSON: ['lacp','stp','ospf','qos','vrrp', ...]
            $table->json('tags')->nullable()->after('equipment_type');
        });
    }

    public function down(): void
    {
        Schema::table('reference_configs', function (Blueprint $table) {
            $table->dropColumn(['equipment_type', 'tags']);
        });
    }
};
