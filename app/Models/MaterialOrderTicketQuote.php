<?php

namespace App\Models;

use App\Support\FileStorage;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MaterialOrderTicketQuote extends Model
{
    protected $fillable = [
        'ticket_id',
        'supplier_id',
        'amount',
        'file_path',
        'note',
        'created_by',
    ];

    protected $casts = [
        'amount' => 'decimal:3',
    ];

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(MaterialOrderTicket::class, 'ticket_id');
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function getFileUrlAttribute(): ?string
    {
        return FileStorage::url($this->file_path);
    }
}
