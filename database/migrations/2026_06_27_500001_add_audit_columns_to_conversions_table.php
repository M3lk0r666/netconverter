<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('conversions', function (Blueprint $table) {
            $table->json('audit_report')->nullable()->after('features_detected');
            $table->longText('audit_text')->nullable()->after('audit_report');
            $table->timestamp('audited_at')->nullable()->after('audit_text');
        });
    }

    public function down(): void
    {
        Schema::table('conversions', function (Blueprint $table) {
            $table->dropColumn(['audit_report', 'audit_text', 'audited_at']);
        });
    }
};
