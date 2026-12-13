<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('price_analysis_items', function (Blueprint $table) {
            // Null keeps existing lines on the analysis currency and its saved exchange rate.
            $table->foreignId('item_currency_id')->nullable()->after('list_price')
                ->constrained('currencies')->restrictOnDelete();
            $table->decimal('item_currency_rate', 14, 4)->nullable()->after('item_currency_id');
        });
    }

    public function down(): void
    {
        Schema::table('price_analysis_items', function (Blueprint $table) {
            $table->dropForeign(['item_currency_id']);
            $table->dropColumn(['item_currency_id', 'item_currency_rate']);
        });
    }
};
