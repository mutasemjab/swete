<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MaterialOrderTicketItem extends Model
{
    protected $fillable = [
        'ticket_id',
        'material_id',
        'quantity',
        'price',
        'note',
    ];

    protected $casts = [
        'quantity' => 'decimal:3',
        'price'    => 'decimal:4',
    ];

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(MaterialOrderTicket::class, 'ticket_id');
    }

    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class);
    }
}
