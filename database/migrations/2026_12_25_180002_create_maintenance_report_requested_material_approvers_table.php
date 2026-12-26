<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The Settings-managed pool of users who must unanimously approve releasing a report's
        // REQUESTED materials (transfer into the technician's stock) — separate pool from
        // maintenance_report_material_approvers, which governs materials already consumed.
        Schema::create('maintenance_report_requested_material_approvers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('maintenance_report_requested_material_approvers');
    }
};
