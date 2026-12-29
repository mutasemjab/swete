<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class X8Item extends Model
{
    protected $table = 'x8_items';

    protected $fillable = [
        'x8_id',
        'price_analysis_item_id',
        'required_discount_percent',
        'notes',
        'approval_status',
        'granted_discount_percent',
        'attachment_name',
        'attachment_path',
        'decided_by',
        'decided_at',
        'line_snapshot',
    ];

    protected $casts = [
        'line_snapshot' => 'array',
        'granted_discount_percent' => 'decimal:2',
        'decided_at' => 'datetime',
        'required_discount_percent' => 'decimal:2',
        'notes'                     => 'array',
    ];

    public function getAttachmentUrlAttribute(): ?string
    {
        return \App\Support\FileStorage::url($this->attachment_path);
    }

    public function displayItem(): PriceAnalysisItem
    {
        if (! $this->line_snapshot) {
            return $this->item;
        }

        return new PriceAnalysisItem($this->line_snapshot);
    }

    public function x8(): BelongsTo
    {
        return $this->belongsTo(X8::class, 'x8_id');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(PriceAnalysisItem::class, 'price_analysis_item_id');
    }
}
