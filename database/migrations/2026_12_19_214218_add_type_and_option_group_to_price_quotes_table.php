<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('price_quotes', function (Blueprint $table) {
            $table->string('type', 20)->default('quotation')->after('tender_id');
            // Sibling pricing options for the same customer/need share this token — nullable, no FK,
            // just a grouping key (see PriceQuoteController::addOption()).
            $table->string('option_group', 36)->nullable()->after('type');
        });
    }

    public function down(): void
    {
        Schema::table('price_quotes', function (Blueprint $table) {
            $table->dropColumn(['type', 'option_group']);
        });
    }
};
