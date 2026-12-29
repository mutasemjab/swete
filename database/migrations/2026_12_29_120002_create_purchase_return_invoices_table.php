<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The reverse of a PurchaseInvoice: goods go back OUT to the supplier, so it auto-creates an
 * 'issue' StockVoucher instead of a 'receipt' one (see PurchaseReturnInvoiceController::store()).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchase_return_invoices', function (Blueprint $table) {
            $table->id();
            $table->string('number')->unique();
            $table->foreignId('supplier_id')->constrained('suppliers')->restrictOnDelete();
            $table->foreignId('warehouse_id')->constrained('warehouses')->restrictOnDelete();
            $table->foreignId('purchase_invoice_id')->nullable()->constrained('purchase_invoices')->nullOnDelete();
            $table->foreignId('stock_voucher_id')->nullable()->constrained('stock_vouchers')->nullOnDelete();
            $table->date('date');
            $table->text('notes')->nullable();
            $table->decimal('subtotal', 14, 3)->default(0);
            $table->decimal('total', 14, 3)->default(0);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });

        Schema::create('purchase_return_invoice_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_return_invoice_id')->constrained('purchase_return_invoices')->cascadeOnDelete();
            $table->foreignId('material_id')->constrained('materials')->restrictOnDelete();
            $table->decimal('quantity', 14, 3);
            $table->decimal('unit_price', 14, 4);
            $table->decimal('total', 14, 3);
            $table->string('notes')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_return_invoice_items');
        Schema::dropIfExists('purchase_return_invoices');
    }
};
