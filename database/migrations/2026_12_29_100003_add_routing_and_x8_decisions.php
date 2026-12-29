<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_responsibles', function (Blueprint $table) {
            $table->string('channel')->primary();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
        });

        Schema::table('x8_items', function (Blueprint $table) {
            $table->decimal('granted_discount_percent', 5, 2)->nullable();
            $table->string('attachment_name')->nullable();
            $table->string('attachment_path')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->json('line_snapshot')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('x8_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('decided_by');
            $table->dropColumn(['granted_discount_percent', 'attachment_name', 'attachment_path', 'decided_at', 'line_snapshot']);
        });
        Schema::dropIfExists('order_responsibles');
    }
};
