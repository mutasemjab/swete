<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('external_material_order_tickets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ticket_id')->constrained('material_order_tickets')->cascadeOnDelete();
            $table->string('item')->nullable();
            $table->string('location')->nullable();
            $table->string('spare_part_name')->nullable();
            $table->string('part_number')->nullable();
            $table->decimal('list_price', 14, 4)->nullable();
            $table->decimal('qty', 14, 3)->nullable();
            $table->decimal('total', 14, 4)->nullable();
            $table->string('lead_time')->nullable();
            $table->string('sc')->nullable();
            $table->string('state')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('external_material_order_tickets');
    }
};
