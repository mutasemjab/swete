<?php

namespace App\Support;

use App\Models\MaterialStock;
use App\Models\StockVoucher;
use App\Models\User;
use App\Models\Warehouse;

/**
 * Keeps a field technician's own van/stock warehouse topped up as they use materials — see
 * MaintenanceReport::createIssueVoucher(), which later draws the real issue down from this same
 * warehouse once a report's materials are approved.
 */
class TechnicianWarehouse
{
    /**
     * @param  array<int, array{material_id: int, quantity: string}>  $materials  One report's
     *     just-submitted materials-used lines (same shape ManagesMaintenanceReportFields::
     *     syncMaterials() consumes).
     */
    public static function topUp(User $technician, array $materials, string $referenceNo): ?StockVoucher
    {
        if (! $technician->warehouse_id || empty($materials)) {
            return null;
        }

        $onHand = MaterialStock::where('warehouse_id', $technician->warehouse_id)->pluck('quantity', 'material_id');

        $shortfalls = [];
        foreach ($materials as $row) {
            $shortfall = (float) $row['quantity'] - (float) ($onHand[$row['material_id']] ?? 0);
            if ($shortfall > 0) {
                // A report may legitimately list the same material twice (e.g. two separate lines);
                // their shortfalls add up rather than overwriting each other.
                $shortfalls[$row['material_id']] = ($shortfalls[$row['material_id']] ?? 0) + $shortfall;
            }
        }

        if (empty($shortfalls)) {
            return null;
        }

        return self::transferToTechnician($technician, $shortfalls, $referenceNo);
    }

    /**
     * Draft transfer voucher moving exactly these material/quantity lines from the main warehouse
     * into a technician's own warehouse — shared by topUp() (shortfall-based, ahead of consumption)
     * and by releasing materials a technician explicitly requested (see
     * MaintenanceReport::createRequestedMaterialsTransferVoucher()).
     *
     * @param  array<int, float|string>  $quantitiesByMaterialId
     */
    public static function transferToTechnician(User $technician, array $quantitiesByMaterialId, string $referenceNo): ?StockVoucher
    {
        if (! $technician->warehouse_id || empty($quantitiesByMaterialId)) {
            return null;
        }

        $source = Warehouse::where('is_main', true)->where('status', true)->where('id', '!=', $technician->warehouse_id)->first()
            ?? Warehouse::where('status', true)->where('id', '!=', $technician->warehouse_id)->first();

        if (! $source) {
            return null;
        }

        $voucher = StockVoucher::create([
            'type'                     => 'transfer',
            'number'                   => StockVoucher::nextNumber('transfer'),
            'warehouse_id'             => $source->id,
            'destination_warehouse_id' => $technician->warehouse_id,
            'date'                     => now()->toDateString(),
            'reference_no'             => $referenceNo,
            'notes'                    => __('maintenance.technician_transfer_note', ['number' => $referenceNo]),
            'status'                   => 'draft',
            'created_by'               => $technician->id,
        ]);

        foreach ($quantitiesByMaterialId as $materialId => $quantity) {
            $voucher->items()->create(['material_id' => $materialId, 'quantity' => $quantity]);
        }

        // Deliberately left in 'draft' — see Phase I plan: posting means the material has
        // physically been handed to the technician, which a warehouse person confirms manually.
        return $voucher;
    }
}
