<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** The last engineer-approved "device settings" for one unit — shared across every technician. */
class EquipmentUnitSetup extends Model
{
    protected $fillable = [
        'equipment_unit_id',
        'config_answers',
        'updated_by',
    ];

    protected $casts = [
        'config_answers' => 'array',
    ];

    public function equipmentUnit(): BelongsTo
    {
        return $this->belongsTo(EquipmentUnit::class);
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
