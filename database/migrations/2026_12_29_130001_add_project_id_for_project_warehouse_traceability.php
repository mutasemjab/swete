<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Every active project gets its own dedicated warehouse (see Project::provisionWarehouse(),
 * triggered on the model's `saved` event). Purchase orders/invoices carry the project down from
 * the ticket that requested them, and the transfer voucher that moves received stock from the
 * main warehouse into the project's warehouse keeps that same project_id — so the warehouse
 * movements report can show, per project warehouse, what came in and its value.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('warehouses', function (Blueprint $table) {
            $table->foreignId('project_id')->nullable()->unique()->after('branch_id')->constrained('projects')->nullOnDelete();
        });

        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->foreignId('project_id')->nullable()->after('warehouse_id')->constrained('projects')->nullOnDelete();
        });

        Schema::table('purchase_invoices', function (Blueprint $table) {
            $table->foreignId('project_id')->nullable()->after('warehouse_id')->constrained('projects')->nullOnDelete();
        });

        Schema::table('stock_vouchers', function (Blueprint $table) {
            $table->foreignId('project_id')->nullable()->after('destination_warehouse_id')->constrained('projects')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('stock_vouchers', function (Blueprint $table) {
            $table->dropConstrainedForeignId('project_id');
        });

        Schema::table('purchase_invoices', function (Blueprint $table) {
            $table->dropConstrainedForeignId('project_id');
        });

        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('project_id');
        });

        Schema::table('warehouses', function (Blueprint $table) {
            $table->dropConstrainedForeignId('project_id');
        });
    }
};
