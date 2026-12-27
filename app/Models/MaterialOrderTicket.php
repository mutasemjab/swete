<?php

namespace App\Models;

use App\Support\FileStorage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * A simple, company-wide "I need this material/item" ticket — see item 13 of the Dec 2026 batch.
 * Distinct from Warehouse\MaterialRequest (internal warehouse-to-warehouse transfer request) and
 * ExternalPurchases\PurchaseRequest (the full supplier-first procurement flow).
 */
class MaterialOrderTicket extends Model
{
    use LogsActivity;

    protected $fillable = [
        'number',
        'requested_by',
        'description',
        'project_id',
        'price_quote_id',
        'photo_path',
        'status',
        'fulfillment_status',
        'purchase_order_id',
    ];

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function priceQuote(): BelongsTo
    {
        return $this->belongsTo(PriceQuote::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(MaterialOrderTicketItem::class, 'ticket_id');
    }

    public function quotes(): HasMany
    {
        return $this->hasMany(MaterialOrderTicketQuote::class, 'ticket_id');
    }

    public function externalOrders(): HasMany
    {
        return $this->hasMany(ExternalMaterialOrderTicket::class, 'ticket_id');
    }

    public function visibleUsers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'material_order_ticket_visibility', 'ticket_id', 'user_id');
    }

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    public function getPhotoUrlAttribute(): ?string
    {
        return FileStorage::url($this->photo_path);
    }

    public function isOpen(): bool
    {
        return $this->status === 'open';
    }

    /** The requester, anyone explicitly shared with, and every warehouse.view holder (for fulfillment). */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->can('warehouse.view')) {
            return $query;
        }

        return $query->where(fn ($q) => $q->where('requested_by', $user->id)
            ->orWhereHas('visibleUsers', fn ($v) => $v->whereKey($user->id)));
    }

    public static function nextNumber(): string
    {
        $year  = now()->format('Y');
        $count = static::whereYear('created_at', $year)->count() + 1;

        return sprintf('MOT-%s-%05d', $year, $count);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnlyDirty()->logAll();
    }
}
