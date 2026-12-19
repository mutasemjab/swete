<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // One shared "device settings" snapshot per unit (phase, compressor/circuit/fan counts) —
    // any technician who later opens the same unit sees the last engineer-approved answers,
    // instead of each technician's own browser remembering its own copy. Written only from
    // MaintenanceReport::approveContent(), never directly from the technician portal.
    public function up(): void
    {
        Schema::create('equipment_unit_setups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('equipment_unit_id')->unique()->constrained()->cascadeOnDelete();
            $table->json('config_answers');
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('equipment_unit_setups');
    }
};
