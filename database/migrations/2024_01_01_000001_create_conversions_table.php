<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('conversions', function (Blueprint $table) {
            $table->id();
            $table->string('vendor', 20);
            $table->string('role', 30);
            $table->longText('source_config');
            $table->longText('result_config');
            $table->text('notes')->nullable();
            $table->string('provider_used', 20)->default('anthropic');
            $table->string('model_used', 60)->nullable();
            $table->timestamps();

            $table->index(['vendor', 'role']);
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('conversions');
    }
};
