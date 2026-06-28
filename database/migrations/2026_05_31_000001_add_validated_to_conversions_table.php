<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('conversions', function (Blueprint $table) {
            $table->boolean('validated')->default(false)->after('model_used');
            $table->text('validation_notes')->nullable()->after('validated');
            $table->index('validated');
        });
    }

    public function down(): void
    {
        Schema::table('conversions', function (Blueprint $table) {
            $table->dropIndex(['validated']);
            $table->dropColumn(['validated', 'validation_notes']);
        });
    }
};
