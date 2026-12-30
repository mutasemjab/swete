<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('maintenance_reports', function (Blueprint $table) {
            $table->string('creator_signature_path')->nullable()->after('created_by');
            $table->string('customer_signature_path')->nullable()->after('creator_signature_path');
        });
    }

    public function down(): void
    {
        Schema::table('maintenance_reports', function (Blueprint $table) {
            $table->dropColumn(['creator_signature_path', 'customer_signature_path']);
        });
    }
};
