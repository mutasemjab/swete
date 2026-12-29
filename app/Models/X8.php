<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/* One editable request per analysis with its own revision history. */
class X8 extends Model
{
    protected $table = 'x8';

    protected $fillable = [
        'number',
        'version',
        'is_current',
        'root_id',
        'price_analysis_id',
        'created_by',
    ];

    protected $casts = [
        'version'    => 'integer',
        'is_current' => 'boolean',
    ];

    public static function nextNumber(): string
    {
        $year = now()->format('Y');
        $last = static::where('number', 'like', "X8-{$year}-%")->orderByDesc('number')->lockForUpdate()->value('number');
        $count = $last ? (int) explode('-', $last)[2] + 1 : 1;

        return sprintf('X8-%s-%05d-R0', $year, $count);
    }

    /** The stable "X8-YYYY-00001" part of the number, with its "-R{n}" revision suffix stripped off. */
    public function getBaseNumberAttribute(): string
    {
        return preg_replace('/-R\d+$/', '', $this->number);
    }

    public function priceAnalysis(): BelongsTo
    {
        return $this->belongsTo(PriceAnalysis::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(X8Item::class, 'x8_id');
    }

    /** Only meaningful on a frozen/archived row — the still-editable live header it was cloned from. */
    public function root(): BelongsTo
    {
        return $this->belongsTo(self::class, 'root_id');
    }

    /** Only meaningful on the live (is_current=true) row — its frozen decision history, newest first. */
    public function versions(): HasMany
    {
        return $this->hasMany(self::class, 'root_id')->orderByDesc('version');
    }

    /** Freeze the selected rows, their original product details and their attachment paths. */
    public function archiveCurrentVersion(): self
    {
        $this->loadMissing('items.item');

        $oldNumber  = $this->number;
        $oldVersion = $this->version;

        $this->update([
            'number'  => $this->base_number . '-R' . $oldVersion,
            'version' => $oldVersion + 1,
        ]);

        $archive = $this->replicate(['root_id']);
        $archive->number     = $oldNumber;
        $archive->is_current = false;
        $archive->version    = $oldVersion;
        $archive->root_id    = $this->id;
        $archive->save();

        foreach ($this->items as $x8Item) {
            $archive->items()->create([
                ...$x8Item->attributesToArray(),
                'line_snapshot' => $x8Item->item->attributesToArray(),
            ]);
        }

        return $archive;
    }
}
