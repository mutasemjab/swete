<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * The reverse of a PurchaseInvoice: goods go back OUT to the supplier, so it auto-creates an
 * 'issue' StockVoucher instead of a 'receipt' one — see PurchaseReturnInvoiceController::store().
 */
class PurchaseReturnInvoice extends Model
{
    use LogsActivity;

    protected $fillable = [
        'number',
        'supplier_id',
        'warehouse_id',
        'purchase_invoice_id',
        'stock_voucher_id',
        'date',
        'notes',
        'subtotal',
        'total',
        'created_by',
    ];

    protected $casts = [
        'date'     => 'date',
        'subtotal' => 'decimal:3',
        'total'    => 'decimal:3',
    ];

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function purchaseInvoice(): BelongsTo
    {
        return $this->belongsTo(PurchaseInvoice::class);
    }

    public function stockVoucher(): BelongsTo
    {
        return $this->belongsTo(StockVoucher::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(PurchaseReturnInvoiceItem::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public static function nextNumber(): string
    {
        $year  = now()->format('Y');
        $count = static::whereYear('created_at', $year)->count() + 1;

        return sprintf('PRET-%s-%05d', $year, $count);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnlyDirty()->logAll();
    }
}
