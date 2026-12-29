<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('analysis_notes', function (Blueprint $table) {
            $table->id();
            $table->string('number', 40)->unique();
            $table->string('title', 500);
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::table('price_analysis_items', function (Blueprint $table) {
            $table->foreignId('shipping_currency_id')->nullable()->constrained('currencies')->restrictOnDelete();
            $table->decimal('shipping_currency_rate', 14, 4)->nullable();
            $table->decimal('shipping_amount', 14, 3)->nullable();
            $table->json('analysis_notes')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('price_analysis_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('shipping_currency_id');
            $table->dropColumn(['shipping_currency_rate', 'shipping_amount', 'analysis_notes']);
        });
        Schema::dropIfExists('analysis_notes');
    }
};
