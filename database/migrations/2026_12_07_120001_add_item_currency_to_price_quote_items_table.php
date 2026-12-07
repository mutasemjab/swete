<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('price_quote_items', function (Blueprint $table) {
            $table->foreignId('item_currency_id')
                ->nullable()
                ->after('unit_id')
                ->constrained('currencies')
                ->nullOnDelete();

            // Rate snapshot: 1 unit of this currency = exchange_rate JOD at time of quote creation.
            // Stored so historical quotes keep their original conversion even if rates change later.
            $table->decimal('item_currency_rate', 14, 4)->nullable()->after('item_currency_id');
        });
    }

    public function down(): void
    {
        Schema::table('price_quote_items', function (Blueprint $table) {
            $table->dropForeign(['item_currency_id']);
            $table->dropColumn(['item_currency_id', 'item_currency_rate']);
        });
    }
};
