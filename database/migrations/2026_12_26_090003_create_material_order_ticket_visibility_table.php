<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Per-ticket extra viewers, chosen by the requester — plain per-employee sharing, not
        // role-based. Every warehouse.view holder can already see every ticket regardless of this
        // list (for fulfillment) — see MaterialOrderTicket::scopeVisibleTo().
        Schema::create('material_order_ticket_visibility', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ticket_id')->constrained('material_order_tickets')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['ticket_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('material_order_ticket_visibility');
    }
};
