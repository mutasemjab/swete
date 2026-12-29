<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MaterialStockMovement extends Model
{
    public $timestamps = true;

    protected $fillable = [
        'material_id',
        'warehouse_id',
        'type',
        'quantity',
        'stock_voucher_id',
        'moved_at',
    ];

    protected $casts = [
        'quantity' => 'decimal:3',
        'moved_at' => 'datetime',
    ];

    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function stockVoucher(): BelongsTo
    {
        return $this->belongsTo(StockVoucher::class);
    }

    /** This quantity's money value, from the matching line's unit cost on the voucher — null if
     *  that voucher type never carries a cost (e.g. a plain issue). Expects stockVoucher.items
     *  eager-loaded; falls back to a query otherwise. */
    public function getValueAttribute(): ?float
    {
        $item = $this->relationLoaded('stockVoucher') && $this->stockVoucher?->relationLoaded('items')
            ? $this->stockVoucher->items->firstWhere('material_id', $this->material_id)
            : $this->stockVoucher?->items()->where('material_id', $this->material_id)->first();

        return $item && $item->unit_cost !== null ? (float) $item->unit_cost * (float) $this->quantity : null;
    }
}
