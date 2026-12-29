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

/** Common header for material requests, quoted items and project purchase requests. */
class MaterialOrderTicket extends Model
{
    use LogsActivity;

    protected $fillable = [
        'number',
        'channel',
        'reminder_id',
        'requested_by',
        'description',
        'project_id',
        'price_quote_id',
        'photo_path',
        'status',
        'fulfillment_status',
        'purchase_order_id',
    ];

    public function reminder(): BelongsTo
    {
        return $this->belongsTo(PurchaseRequestReminder::class, 'reminder_id');
    }

    public function scopeForChannel(Builder $query, string $channel): Builder
    {
        return $query->where(fn ($q) => $q->whereHas('items', fn ($i) => $i->where('channel', $channel)
            ->whereNull('purchase_order_id')->whereNull('purchase_request_id'))
            ->orWhere(fn ($empty) => $empty->doesntHave('items')->where('channel', $channel)));
    }

    public function scopeAssignedTo(Builder $query, User $user): Builder
    {
        $channel = OrderResponsible::channelFor($user);

        return $channel ? $query->where('status', 'open')->where(fn ($q) => $q->whereNull('fulfillment_status')
            ->orWhere('fulfillment_status', '!=', 'done'))->forChannel($channel) : $query->whereRaw('1 = 0');
    }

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

        $channel = OrderResponsible::channelFor($user);

        return $query->where(fn ($q) => $q->where('requested_by', $user->id)
            ->when($channel, fn ($q) => $q->orWhere(fn ($own) => $own->forChannel($channel)))
            ->orWhereHas('visibleUsers', fn ($v) => $v->whereKey($user->id)));
    }

    public static function nextNumber(): string
    {
        $year  = now()->format('Y');
        $last = static::where('number', 'like', "MOT-{$year}-%")->orderByDesc('number')->lockForUpdate()->value('number');
        $count = $last ? (int) explode('-', $last)[2] + 1 : 1;

        return sprintf('MOT-%s-%05d', $year, $count);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnlyDirty()->logAll();
    }
}
