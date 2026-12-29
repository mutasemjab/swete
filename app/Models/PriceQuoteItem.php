<?php

namespace App\Models;

use App\Models\Currency;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PriceQuoteItem extends Model
{
    protected $fillable = [
        'price_quote_id',
        'material_id',
        'ciat_model',
        'unit_id',
        'item_currency_id',
        'item_currency_rate',
        'quantity',
        'unit_price',
        'total',
        'notes',
    ];

    protected $casts = [
        'quantity'           => 'decimal:3',
        'unit_price'         => 'decimal:3',
        'total'              => 'decimal:3',
        'item_currency_rate' => 'decimal:4',
        'notes'              => 'array',
    ];

    public function descriptionLines(): array
    {
        $name = (string) $this->material?->localized_name;
        if (! $this->material?->is_ciat && ! filled($this->ciat_model)) {
            return [$name];
        }

        $lines = preg_split('~\s*(?:/|\R)\s*~u', trim($name), -1, PREG_SPLIT_NO_EMPTY) ?: [''];
        if (filled($this->ciat_model)) {
            $lines[1] = trim(($lines[1] ?? '').' '.$this->ciat_model);
        }

        return $lines;
    }

    public function priceQuote(): BelongsTo
    {
        return $this->belongsTo(PriceQuote::class);
    }

    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function itemCurrency(): BelongsTo
    {
        return $this->belongsTo(Currency::class, 'item_currency_id');
    }

    /** Usually at most one row (one per project this item was ever assigned under) — see ProjectItemAssignment. */
    public function assignments(): HasMany
    {
        return $this->hasMany(ProjectItemAssignment::class, 'price_quote_item_id');
    }
}
