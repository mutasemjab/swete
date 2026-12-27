<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('material_order_tickets', function (Blueprint $table) {
            $table->foreignId('project_id')->nullable()->after('description')->constrained('projects')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('material_order_tickets', function (Blueprint $table) {
            $table->dropConstrainedForeignId('project_id');
        });
    }
};
