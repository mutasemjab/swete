<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A ticket may be photo-only (description/items both empty) — see MaterialOrderTicketItem.
        Schema::create('material_order_tickets', function (Blueprint $table) {
            $table->id();
            $table->string('number')->unique();
            $table->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            $table->text('description')->nullable();
            $table->string('photo_path')->nullable();
            $table->enum('status', ['open', 'converted', 'cancelled'])->default('open');
            // Set once a supplier quote on this ticket is converted — see
            // MaterialOrderTicketController::convertQuoteToPurchaseOrder().
            $table->foreignId('purchase_order_id')->nullable()->constrained('purchase_orders')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('material_order_tickets');
    }
};
