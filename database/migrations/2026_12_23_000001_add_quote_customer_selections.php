<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('price_quotes', function (Blueprint $table) {
            $table->foreignId('customer_version_id')->nullable()->constrained('price_quotes')->nullOnDelete();
            $table->foreignId('accepted_version_id')->nullable()->constrained('price_quotes')->nullOnDelete();
            $table->decimal('currency_rate', 18, 8)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('price_quotes', function (Blueprint $table) {
            $table->dropConstrainedForeignId('customer_version_id');
            $table->dropConstrainedForeignId('accepted_version_id');
            $table->dropColumn('currency_rate');
        });
    }
};
