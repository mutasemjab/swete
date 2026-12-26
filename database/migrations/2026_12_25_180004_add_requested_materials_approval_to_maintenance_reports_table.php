<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('maintenance_reports', function (Blueprint $table) {
            // Mirrors materials_approval_status, but for the separate requested-materials list.
            // Approval triggers an automatic DRAFT stock-transfer voucher (main warehouse -> the
            // reporting technician's own warehouse) — see
            // MaintenanceReport::createRequestedMaterialsTransferVoucher(). Release additionally
            // requires this report's price quote (if any) to already be customer-accepted — see
            // MaintenanceReport::releaseRequestedMaterialsIfReady().
            $table->enum('requested_materials_approval_status', ['none', 'pending', 'approved', 'rejected'])
                ->default('none')->after('materials_approval_status');
            $table->foreignId('requested_materials_transfer_voucher_id')->nullable()->after('issue_voucher_id');
            // Explicit (short) constraint name — the auto-generated one exceeds MySQL's 64-char limit.
            $table->foreign('requested_materials_transfer_voucher_id', 'maintenance_reports_req_mat_voucher_fk')
                ->references('id')->on('stock_vouchers')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('maintenance_reports', function (Blueprint $table) {
            $table->dropForeign('maintenance_reports_req_mat_voucher_fk');
            $table->dropColumn('requested_materials_transfer_voucher_id');
            $table->dropColumn('requested_materials_approval_status');
        });
    }
};
