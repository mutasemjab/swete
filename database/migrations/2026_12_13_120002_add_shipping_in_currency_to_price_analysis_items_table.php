<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('price_analysis_items', function (Blueprint $table) {
            // Preserve the entered amount without a lossy round trip through the JOD snapshot.
            // Null identifies older rows whose shipping was entered directly in JOD.
            $table->decimal('shipping_in_currency', 14, 3)->nullable()->after('shipping');
        });
    }

    public function down(): void
    {
        Schema::table('price_analysis_items', function (Blueprint $table) {
            $table->dropColumn('shipping_in_currency');
        });
    }
};
