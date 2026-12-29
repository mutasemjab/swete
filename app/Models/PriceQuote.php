<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;
use Illuminate\Validation\ValidationException;

class PriceQuote extends Model
{
    use LogsActivity;

    protected $fillable = [
        'number',
        'tender_id',
        'type',
        'option_group',
        'tender_sequence',
        'customer_id',
        'date',
        'status',
        'subtotal',
        'discount_type',
        'discount_value',
        'discount_amount',
        'total',
        'branch_id',
        'logo_slots',
        'currency_id',
        'validity_weeks',
        'supply_scope_id',
        'delivery_term_id',
        'winching_included',
        'sales_tax_included',
        'customs_fees_included',
        'include_boiler_note',
        'additional_terms',
        'notes',
        'assigned_to',
        'invoice_id',
        'created_by',
        'is_current',
        'version',
        'root_id',
        'customer_version_id',
        'accepted_version_id',
        'currency_rate',
    ];

    protected $casts = [
        'logo_slots' => 'array',
        'date'                  => 'date',
        'subtotal'              => 'decimal:3',
        'total'                 => 'decimal:3',
        'discount_value'        => 'decimal:3',
        'discount_amount'       => 'decimal:3',
        'winching_included'     => 'boolean',
        'sales_tax_included'    => 'boolean',
        'customs_fees_included' => 'boolean',
        'include_boiler_note'   => 'boolean',
        'is_current'            => 'boolean',
        'currency_rate'         => 'decimal:8',
    ];

    public function logoPaths(): array
    {
        $paths = $this->branch?->quoteLogoPaths() ?? [];

        return $this->logo_slots === null ? $paths : array_intersect_key($paths, array_flip($this->logo_slots));
    }

    public function tender(): BelongsTo
    {
        return $this->belongsTo(Tender::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class);
    }

    public function supplyScope(): BelongsTo
    {
        return $this->belongsTo(QuoteSupplyScope::class, 'supply_scope_id');
    }

    public function deliveryTerm(): BelongsTo
    {
        return $this->belongsTo(QuoteDeliveryTerm::class, 'delivery_term_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(PriceQuoteItem::class);
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function installments(): HasMany
    {
        return $this->hasMany(PriceQuoteInstallment::class)->orderBy('sort_order');
    }

    /** Only meaningful on a frozen/archived row — the still-editable live quote it was cloned from. */
    public function root(): BelongsTo
    {
        return $this->belongsTo(self::class, 'root_id');
    }

    /** Only meaningful on the live (is_current=true) row — its frozen edit history, newest first. */
    public function versions(): HasMany
    {
        return $this->hasMany(self::class, 'root_id')->orderByDesc('version');
    }

    public function customerVersion(): BelongsTo
    {
        return $this->belongsTo(self::class, 'customer_version_id');
    }

    public function acceptedVersion(): BelongsTo
    {
        return $this->belongsTo(self::class, 'accepted_version_id');
    }

    /** Conversions follow the customer's exact accepted revision, including archived revisions. */
    public function conversionVersion(): self
    {
        $live = $this->is_current ? $this : $this->root;
        if ($live?->option_group && ! $live->accepted_version_id
            && static::where('option_group', $live->option_group)->where('is_current', true)->whereNotNull('accepted_version_id')->exists()) {
            throw ValidationException::withMessages(['version_id' => __('quotations.convert_selected_option')]);
        }
        return $live?->acceptedVersion ?? $this;
    }

    /** Price per unit expressed in this revision's quote currency. */
    public function convertedUnitPrice(PriceQuoteItem $item): float
    {
        if (! $item->item_currency_id || $item->item_currency_id === $this->currency_id) {
            return (float) $item->unit_price;
        }

        $quoteRate = (float) ($this->currency_rate ?? $this->currency?->exchange_rate ?? 1);
        $itemRate = (float) ($item->item_currency_rate ?? $item->itemCurrency?->exchange_rate ?? 1);

        return $quoteRate > 0 ? (float) $item->unit_price * $itemRate / $quoteRate : (float) $item->unit_price;
    }

    /**
     * Sibling pricing options sharing this quote's option_group (e.g. a cheaper vs. premium
     * option). Eloquent's own hasMany constraints already add whereNotNull(option_group), so two
     * quotes that both have no option_group never match each other. Does NOT exclude this quote
     * itself (reading $this->id/option_group here would break eager loading via load()/with(),
     * which builds this relation off a blank prototype model) — filter self out at the call site.
     */
    public function siblingOptions(): HasMany
    {
        return $this->hasMany(self::class, 'option_group', 'option_group')->where('is_current', true);
    }

    public function scopeAssignedTo(Builder $query, int $userId): Builder
    {
        return $query->where('assigned_to', $userId);
    }

    /** Assigned but not yet turned into an invoice — what the assignee's reminder counts. */
    public function scopePendingInvoice(Builder $query): Builder
    {
        return $query->whereNull('invoice_id');
    }

    /** The stable "PQ-YYYY-00001" part of the number, with its "-R{n}" revision suffix stripped off. */
    public function getBaseNumberAttribute(): string
    {
        return preg_replace('/-R\d+$/', '', $this->number);
    }

    /** Locked once it's a project's own origin quote, or an approved Variation Order — never editable past that point. */
    public function isLocked(): bool
    {
        return Project::where('price_quote_id', $this->id)->exists()
            || ProjectVariationOrder::where('price_quote_id', $this->id)->where('status', 'approved')->exists();
    }

    /** Already submitted as a Variation Order and still awaiting a decision — converting it again would duplicate it. */
    public function hasPendingVariationOrder(): bool
    {
        return ProjectVariationOrder::where('price_quote_id', $this->id)->where('status', 'pending')->exists();
    }

    /**
     * A brand-new, distinct quote always starts at revision R0.
     *
     * $tenderSequence is the Nth quote ever created against $tender (1 for the first, 2 for the
     * second, …) — pass the SAME value about to be saved into this quote's own `tender_sequence`
     * column, computed by the caller (see PriceQuoteController::store()), so the number embedded
     * here and the column never drift apart.
     *
     * Tender-linked: reuses the tender's own number digits directly (e.g. tender TND-2026-00007 →
     * quote PQ-2026-00007-R0) — the quote is visually traceable back to its tender at a glance,
     * and needs no separate counter of its own. A second/third quote under the SAME tender
     * (tender_sequence > 1) appends "-{sequence}" so the base number stays unique.
     *
     * Standalone (no tender): falls back to a plain year-scoped counter — counting ONLY genesis
     * rows (root_id IS NULL). Archived revision clones (root_id set by archiveCurrentVersion())
     * must never inflate this count, or the next brand-new quote skips a number (e.g. quote #1
     * gets revised to R1, leaving 2 rows total for just one logical quote — counting both would
     * make the next NEW quote become "#3" instead of "#2").
     */
    public static function nextNumber(?Tender $tender = null, int $tenderSequence = 1): string
    {
        $year = now()->format('Y');

        if ($tender) {
            preg_match('/(\d{5})$/', $tender->number, $matches);
            $base = $matches[1] ?? sprintf('%05d', $tender->id);
            $suffix = $tenderSequence > 1 ? '-' . $tenderSequence : '';

            return static::availableNumber(sprintf('PQ-%s-%s%s', $year, $base, $suffix));
        }

        // Scoped to OTHER standalone quotes only — a tender-linked quote never uses this counter
        // at all (it reuses its tender's own digits above), so mixing it into this count would
        // just make the standalone sequence skip numbers for no visible reason.
        $count = static::whereYear('created_at', $year)->whereNull('tender_id')->whereNull('root_id')->count() + 1;

        return static::availableNumber(sprintf('PQ-%s-%05d', $year, $count));
    }

    private static function availableNumber(string $base): string
    {
        $candidate = $base;
        $collision = 0;
        // Tender and standalone counters can share the same digits. Do not reuse any revision chain.
        while (static::where('number', 'like', $candidate.'-R%')->exists()) {
            $candidate = $base.'-Q'.++$collision;
        }
        return $candidate.'-R0';
    }

    public function recalculateTotals(): void
    {
        $this->loadMissing('currency');
        $subtotal = $this->items()->with('itemCurrency')->get()->sum(
            fn ($item) => round((float) $item->quantity * $this->convertedUnitPrice($item), 3)
        );

        $discount = static::resolveDiscount($subtotal, $this->discount_type, (float) $this->discount_value);

        $this->update([
            'subtotal'        => $subtotal,
            'discount_amount' => $discount,
            'total'           => $subtotal - $discount,
        ]);
    }

    /** The amount actually deducted: a fixed value, or a percentage of the subtotal — never more than the subtotal. */
    public static function resolveDiscount(float $subtotal, ?string $type, float $value): float
    {
        $amount = $type === 'percent' ? $subtotal * $value / 100 : $value;

        return round(min(max($amount, 0), $subtotal), 3);
    }

    /**
     * Freezes the current DB state (header + items + installments) into a new, read-only row and
     * returns it — called by the controller right before applying an edit, so nothing is ever
     * silently overwritten. The quote's number carries its revision right in it everywhere
     * (PQ-2026-00001-R0, then -R1, -R2... on every subsequent edit — same base number throughout,
     * a genuinely new quote gets its own fresh base number instead, see nextNumber()). Since
     * `number` is unique, the live row must move onto its new revision number FIRST, before the
     * frozen snapshot can take over the one it just vacated.
     */
    public function archiveCurrentVersion(): self
    {
        $this->loadMissing(['items', 'installments']);

        $oldNumber  = $this->number;
        $oldVersion = $this->version;

        $this->update([
            'number'  => $this->base_number . '-R' . $oldVersion,
            'version' => $oldVersion + 1,
        ]);

        $archive = $this->replicate(['root_id', 'customer_version_id', 'accepted_version_id']);
        $archive->number     = $oldNumber;
        $archive->is_current = false;
        $archive->version    = $oldVersion;
        $archive->root_id    = $this->id;
        $archive->save();

        foreach ($this->items as $item) {
            $archive->items()->create($item->toArray());
        }

        foreach ($this->installments as $installment) {
            $archive->installments()->create($installment->toArray());
        }

        // A choice identifies the actual revision, even when the live row is edited again.
        foreach (['customer_version_id', 'accepted_version_id'] as $column) {
            if ((int) $this->{$column} === (int) $this->id) {
                $this->update([$column => $archive->id]);
            }
        }

        return $archive;
    }

    /**
     * The "Very Important Notes" clause block for the print document, in a fixed order —
     * each line skipped/worded per the per-quote toggles/selections. See the plan file's
     * Models section for the full rationale behind each step.
     */
    public function getVeryImportantNotesAttribute(): array
    {
        $lines = [];

        if ($this->validity_weeks) {
            $lines[] = __('tenders.quote_note_validity', ['weeks' => $this->validity_weeks]);
        }

        $lines[] = __('tenders.quote_note_technical_submittal');

        if ($this->supplyScope) {
            $lines[] = __('tenders.quote_note_supply_scope', ['scope' => $this->supplyScope->localized_name]);
        }

        $lines[] = __($this->winching_included ? 'tenders.quote_note_winching_included' : 'tenders.quote_note_winching_excluded');

        if ($this->deliveryTerm) {
            $lines[] = __('tenders.quote_note_delivery_term', ['term' => $this->deliveryTerm->localized_name]);
        }

        $lines = array_merge($lines, $this->taxCustomsNoteLines());

        if ($this->include_boiler_note) {
            $lines[] = __('tenders.quote_note_boiler');
        }

        $lines[] = __('tenders.quote_note_items_only');

        if ($this->currency) {
            $lines[] = __('tenders.quote_note_currency', ['code' => $this->currency->code]);
        }

        return array_merge($lines, $this->additionalTermsLines());
    }

    /** Free-text custom points typed by the user, one per line — appended after the auto-generated lines above. */
    private function additionalTermsLines(): array
    {
        return collect(preg_split('/\r\n|\r|\n/', (string) $this->additional_terms))
            ->map(fn ($line) => trim($line))
            ->filter()
            ->values()
            ->all();
    }

    /** Sales tax / customs fees bucket into "included" and "excluded" — a mixed state prints as two lines, a uniform state as one. */
    private function taxCustomsNoteLines(): array
    {
        $included = [];
        $excluded = [];

        $this->sales_tax_included
            ? $included[] = __('tenders.quote_item_sales_tax')
            : $excluded[] = __('tenders.quote_item_sales_tax');

        $this->customs_fees_included
            ? $included[] = __('tenders.quote_item_customs_fees')
            : $excluded[] = __('tenders.quote_item_customs_fees');

        $lines = [];

        if ($included) {
            $lines[] = __('tenders.quote_note_prices_include', ['items' => implode(' ' . __('tenders.and') . ' ', $included)]);
        }

        if ($excluded) {
            $lines[] = __('tenders.quote_note_prices_exclude', ['items' => implode(' ' . __('tenders.and') . ' ', $excluded)]);
        }

        return $lines;
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnlyDirty()->logAll();
    }
}
