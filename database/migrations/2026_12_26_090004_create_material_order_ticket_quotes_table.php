<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A supplier's quote for a ticket — a total amount plus an optional attached file (a photo
        // or PDF of what the supplier sent), not an itemized line-by-line quote. Picking one
        // converts it into a real Purchase Order, priced manually there — see
        // MaterialOrderTicketController::convertQuoteToPurchaseOrder().
        Schema::create('material_order_ticket_quotes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ticket_id')->constrained('material_order_tickets')->cascadeOnDelete();
            $table->foreignId('supplier_id')->constrained('suppliers')->restrictOnDelete();
            $table->decimal('amount', 14, 3);
            $table->string('file_path')->nullable();
            $table->text('note')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('material_order_ticket_quotes');
    }
};
