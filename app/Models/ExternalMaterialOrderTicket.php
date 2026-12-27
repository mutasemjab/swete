<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A plain, free-text procurement line created when a MaterialOrderTicket is marked
 * "transferred to external purchases" — filled in from scratch by whoever handles
 * external sourcing (e.g. an external_purchases_officer), not tied to the Material catalog.
 */
class ExternalMaterialOrderTicket extends Model
{
    protected $fillable = [
        'ticket_id',
        'item',
        'location',
        'spare_part_name',
        'part_number',
        'list_price',
        'qty',
        'total',
        'lead_time',
        'sc',
        'state',
        'created_by',
    ];

    protected $casts = [
        'list_price' => 'decimal:4',
        'qty'        => 'decimal:3',
        'total'      => 'decimal:4',
    ];

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(MaterialOrderTicket::class, 'ticket_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
