<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('price_quotes', fn (Blueprint $table) => $table->json('logo_slots')->nullable());
        Schema::table('price_quote_items', fn (Blueprint $table) => $table->string('ciat_model', 100)->nullable());
    }

    public function down(): void
    {
        Schema::table('price_quote_items', fn (Blueprint $table) => $table->dropColumn('ciat_model'));
        Schema::table('price_quotes', fn (Blueprint $table) => $table->dropColumn('logo_slots'));
    }
};
