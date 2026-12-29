<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The warehouse that actually receives stock is decided on the Purchase Invoice, not the
 * Purchase Order (a PO is just intent to buy — see create_purchase_orders_table's own comment).
 * Keeping the column (nullable) rather than dropping it: existing POs still carry the warehouse
 * they were created against.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->foreignId('warehouse_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->foreignId('warehouse_id')->nullable(false)->change();
        });
    }
};
