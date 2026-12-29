<?php

namespace App\Http\Controllers\Tenders;

use App\Http\Controllers\ModuleController;
use App\Models\AnalysisNote;
use App\Models\Branch;
use App\Models\CiatDiscount;
use App\Models\Currency;
use App\Models\Material;
use App\Models\MaterialCategory;
use App\Models\MaintenanceNotification;
use App\Models\OrderResponsible;
use App\Models\PriceAnalysis;
use App\Models\PriceAnalysisItem;
use App\Models\Tender;
use App\Models\Unit;
use App\Models\X8;
use App\Models\X8Item;
use App\Support\BackNavigation;
use App\Support\FileStorage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PriceAnalysisController extends ModuleController
{
    protected string $module = 'price_analyses';

    public function index(Request $request)
    {
        $query = PriceAnalysis::with(['branch', 'creator', 'currency', 'items'])->where('is_current', true);

        if ($request->filled('branch_id')) {
            $query->where('branch_id', $request->input('branch_id'));
        }

        $analyses = $query->latest()->paginate(20)->withQueryString();
        $branches = Branch::where('status', true)->orderBy('name')->get();

        return $this->moduleView('tenders.price-analyses.index', compact('analyses', 'branches'));
    }

    public function create(Request $request)
    {
        // Reached from a Tender's own "تحليل جديد" button (?tender_id=X) — the link is set
        // automatically in that case. Reached from the module's own index instead, with no tender
        // context at all, a tender must still be picked manually — an analysis is always
        // tender-linked, never created unlinked.
        $tender = $request->filled('tender_id') ? Tender::find($request->input('tender_id')) : null;
        $tenders = $tender ? collect() : Tender::orderByDesc('id')->get();

        return $this->moduleView('tenders.price-analyses.create', [
            'analysis' => null,
            'tender'   => $tender,
            'tenders'  => $tenders,
            ...$this->formOptions(),
        ]);
    }

    public function store(Request $request)
    {
        $validated = $this->validated($request);
        $branch    = Branch::findOrFail($validated['branch_id']);
        $linked    = $this->linkedFields($validated);

        $analysis = DB::transaction(function () use ($request, $validated, $branch, $linked) {
            $analysis = PriceAnalysis::create([
                'number'      => PriceAnalysis::nextNumber(),
                'branch_id'   => $branch->id,
                'currency_id' => $validated['currency_id'],
                'tax_rate'    => $branch->ciat_tax_rate,
                'jd_rate'     => $validated['jd_rate'],
                'with_tax'    => $request->boolean('with_tax'),
                'notes'       => $validated['notes'] ?? null,
                ...$linked,
                'created_by'  => $request->user()->id,
            ]);

            $this->syncItems($analysis, $validated['items'], (float) $validated['jd_rate']);
            return $analysis;
        });

        return redirect()->route('price-analyses.show', [$analysis, 'back' => $request->input('back')])
            ->with('success', __('tenders.price_analysis_added'));
    }

    public function show(Request $request, PriceAnalysis $priceAnalysis)
    {
        $priceAnalysis->load(['branch', 'currency', 'creator', 'items.ciatDiscount', 'items.material', 'items.itemCurrency', 'items.shippingCurrency', 'items.x8', 'versions']);
        // linked() isn't a real polymorphic relation (same convention as Agreement::party()), so it
        // can't be eager-loaded with ->load() — set it individually instead.
        $priceAnalysis->setRelation('linked', $priceAnalysis->linked()->first());

        $backUrl = BackNavigation::url();

        return $this->moduleView('tenders.price-analyses.show', ['analysis' => $priceAnalysis, 'backUrl' => $backUrl]);
    }

    public function edit(Request $request, PriceAnalysis $priceAnalysis)
    {
        abort_unless($priceAnalysis->is_current, 404);
        $priceAnalysis->load('items');
        $priceAnalysis->setRelation('linked', $priceAnalysis->linked()->first());

        $backUrl = BackNavigation::url([$priceAnalysis], 'price-analyses.show');

        return $this->moduleView('tenders.price-analyses.edit', [
            'analysis' => $priceAnalysis,
            'backUrl'  => $backUrl,
            ...$this->formOptions($priceAnalysis),
        ]);
    }

    public function update(Request $request, PriceAnalysis $priceAnalysis)
    {
        abort_unless($priceAnalysis->is_current, 404);

        $validated = $this->validated($request);
        $branch    = Branch::findOrFail($validated['branch_id']);
        $linked    = $this->linkedFields($validated);

        DB::transaction(function () use ($request, $validated, $branch, $linked, $priceAnalysis) {
            $priceAnalysis = PriceAnalysis::whereKey($priceAnalysis->id)->where('is_current', true)->lockForUpdate()->firstOrFail();
            // Only re-snapshot the branch's tax-rate default when the branch itself actually changes —
            // otherwise this analysis keeps whatever rate it was originally created with. jd_rate is
            // always taken from the form now (it's directly editable there), never re-derived from the
            // branch.
            $taxRate = $branch->id === $priceAnalysis->branch_id ? $priceAnalysis->tax_rate : $branch->ciat_tax_rate;

            // Freeze the pre-edit state into a new read-only row before touching anything — this also
            // moves the live row (this one, same id) forward onto its next revision number itself.
            if ($priceAnalysis->linked_type === 'tender' && ($priceAnalysis->linked_id != $linked['linked_id'] || $linked['linked_type'] !== 'tender')
                && $priceAnalysis->x8()->has('items')->exists()) {
                throw ValidationException::withMessages(['items' => __('x8.linked_item')]);
            }
            $archive = $priceAnalysis->archiveCurrentVersion();

            $priceAnalysis->update([
                'branch_id'   => $branch->id,
                'currency_id' => $validated['currency_id'],
                'tax_rate'    => $taxRate,
                'jd_rate'     => $validated['jd_rate'],
                'with_tax'    => $request->boolean('with_tax'),
                'notes'       => $validated['notes'] ?? null,
                ...$linked,
            ]);

            $this->syncItems($priceAnalysis, $validated['items'], (float) $validated['jd_rate'], $archive);
        });

        return redirect()->route('price-analyses.show', [$priceAnalysis, 'back' => $request->input('back')])
            ->with('success', __('tenders.price_analysis_updated'));
    }

    public function showX8(PriceAnalysis $priceAnalysis)
    {
        abort_unless($priceAnalysis->linked_type === 'tender', 404);
        $priceAnalysis->load(['branch', 'items.material', 'items.x8', 'x8']);
        $this->loadLinkedTenderForX8($priceAnalysis);

        return $this->moduleView('tenders.price-analyses.x8-show', ['analysis' => $priceAnalysis]);
    }

    /** Dedicated edit form for the same "X8" header, with the editable fields. */
    public function editX8(PriceAnalysis $priceAnalysis)
    {
        abort_unless($priceAnalysis->is_current, 404);
        abort_unless($priceAnalysis->linked_type === 'tender', 404);
        $priceAnalysis->load(['branch', 'items.material', 'items.x8', 'x8']);
        $this->loadLinkedTenderForX8($priceAnalysis);

        return $this->moduleView('tenders.price-analyses.x8', ['analysis' => $priceAnalysis]);
    }

    public function saveX8(Request $request, PriceAnalysis $priceAnalysis)
    {
        $validated = $request->validate([
            'version' => ['required', 'integer', 'min:0'],
            'analysis_version' => ['required', 'integer', 'min:1'],
            'x8' => ['required', 'array', 'min:1'],
            'x8.*.price_analysis_item_id' => ['required', 'integer', 'distinct'],
            'x8.*.required_discount_percent' => ['required', 'numeric', 'between:0,100', 'regex:/^\d+(\.\d{1,2})?$/'],
            'x8.*.notes' => ['nullable', 'array'],
            'x8.*.notes.*' => ['nullable', 'string', 'max:1000'],
            'x8.*.file' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png,doc,docx,xls,xlsx,zip', 'max:20480'],
            'x8.*.attachment_name' => ['nullable', 'required_with:x8.*.file', 'string', 'max:200'],
        ], ['x8.required' => __('x8.selected')]);

        $uploaded = [];
        try {
            DB::transaction(function () use ($priceAnalysis, $validated, $request, &$uploaded) {
                $analysis = PriceAnalysis::whereKey($priceAnalysis->id)->where('is_current', true)
                    ->where('linked_type', 'tender')->lockForUpdate()->firstOrFail();
                $header = $analysis->x8()->lockForUpdate()->first();
                $isNew = ! $header || ! $header->items()->exists();
                if ((int) $validated['version'] !== ($isNew ? 0 : $header->version) || (int) $validated['analysis_version'] !== (int) $analysis->version) {
                    throw ValidationException::withMessages(['x8' => __('x8.stale')]);
                }
                $lines = $analysis->items()->get()->keyBy('id');
                if ($header) {
                    if ($isNew) {
                        // An older release allocated numbers before any items were submitted.
                        $header->forceFill(['created_by' => $request->user()->id, 'created_at' => now()])->save();
                    } else {
                        $header->archiveCurrentVersion();
                    }
                } else {
                    $header = X8::create([
                        'number' => X8::nextNumber(), 'price_analysis_id' => $analysis->id,
                        'created_by' => $request->user()->id,
                    ]);
                }
                $existing = $header->items()->get()->keyBy('price_analysis_item_id');
                $needsReview = false;
                foreach ($validated['x8'] as $index => $row) {
                    $line = $lines->get($row['price_analysis_item_id']);
                    if (! $line) {
                        throw ValidationException::withMessages(['x8' => __('x8.selected')]);
                    }
                    $entry = $existing->pull($line->id) ?? $header->items()->make([
                        'price_analysis_item_id' => $line->id,
                    ]);
                    $notes = collect($row['notes'] ?? [])->map(fn ($n) => trim((string) $n))->filter(fn ($n) => filled($n))->values()->all();
                    $entry->fill(['required_discount_percent' => $row['required_discount_percent'], 'notes' => $notes ?: null]);
                    if (isset($row['file'])) {
                        $entry->attachment_path = $uploaded[] = FileStorage::store($row['file'], 'x8-items');
                    }
                    if (filled($row['attachment_name'] ?? null)) {
                        $entry->attachment_name = $row['attachment_name'];
                    }
                    if ($entry->attachment_name && ! $entry->attachment_path) {
                        throw ValidationException::withMessages(["x8.$index.file" => __('x8.attachment')]);
                    }
                    if ($entry->isDirty(['required_discount_percent', 'notes', 'attachment_path'])) {
                        $needsReview = true;
                        $entry->fill(['approval_status' => 'pending', 'granted_discount_percent' => null, 'decided_by' => null, 'decided_at' => null]);
                    }
                    $entry->save();
                }

                foreach ($existing as $removed) {
                    $removed->delete();
                }
                $recipient = OrderResponsible::userId('external');
                if ($recipient && $needsReview) {
                    MaintenanceNotification::create([
                        'user_id' => $recipient, 'kind' => 'x8_requested', 'dedupe_key' => 'x8:'.$header->id.':'.$header->version,
                        'data' => ['number' => $header->number, 'x8_id' => $header->id],
                    ]);
                }
            });
        } catch (\Throwable $e) {
            foreach ($uploaded as $path) {
                FileStorage::delete($path);
            }
            throw $e;
        }

        return redirect()->route('price-analyses.x8.show', $priceAnalysis)->with('success', __('tenders.x8_saved'));
    }

    public function destroy(PriceAnalysis $priceAnalysis)
    {
        $priceAnalysis->delete();

        return redirect()->route('price-analyses.index')
            ->with('success', __('tenders.price_analysis_deleted'));
    }

    /**
     * linked() isn't a real relation (see show()/edit() above) — set manually. The attachments
     * card on both X8 pages is tender-scoped (general to the WHOLE X8 section of that tender, not
     * this one analysis), so it only renders when this analysis is actually linked to a tender.
     */
    private function loadLinkedTenderForX8(PriceAnalysis $priceAnalysis): void
    {
        $priceAnalysis->setRelation('linked', $priceAnalysis->linked()->first());

        if ($priceAnalysis->linked_type === 'tender' && $priceAnalysis->linked) {
            $priceAnalysis->linked->load('analysisAttachments');
        }
    }

    private function formOptions(?PriceAnalysis $analysis = null): array
    {
        $savedCurrencyIds = $analysis
            ? $analysis->items->pluck('item_currency_id')->merge($analysis->items->pluck('shipping_currency_id'))->push($analysis->currency_id)->filter()->all()
            : [];

        return [
            'analysisNotes' => AnalysisNote::where('active', true)
                ->orWhereIn('id', $analysis?->items->flatMap(fn ($line) => array_column($line->analysis_notes ?? [], 'id')) ?? [])
                ->orderBy('number')->get(),
            'branches'      => Branch::where('status', true)->orderBy('name')->get(),
            'currencies'    => Currency::where('status', true)->orWhereIn('id', $savedCurrencyIds)->orderBy('code')->get(),
            'ciatDiscounts' => CiatDiscount::where('status', true)->with('material')->get()
                ->sortBy(fn ($discount) => $discount->material?->localized_name)->values(),
            // Excludes CIAT-flagged materials — those belong exclusively to the CIAT path above,
            // never double-offered under "from warehouse" too. Deliberately NOT ->confirmed() —
            // keeps showing draft materials quick-added from this very form (see the "Add Material"
            // button below), same as the Price Quote picker.
            'materials'     => Material::where('status', true)->where('is_ciat', false)->orderBy('name')->get(),
            'materialCategories' => MaterialCategory::orderBy('name')->get(),
            'units'              => Unit::where('status', true)->orderBy('name')->get(),
        ];
    }

    private function validated(Request $request): array
    {
        $validated = $request->validate([
            'branch_id'                  => ['required', 'exists:branches,id'],
            'currency_id'                => ['required', 'exists:currencies,id'],
            'jd_rate'                    => ['required', 'numeric', 'min:0.0001'],
            'with_tax'                   => ['boolean'],
            'notes'                      => ['nullable', 'string'],
            // Always required now — an analysis is never created unlinked (see create()'s own
            // comment): either auto-set from a tender's own page, or picked manually on this form.
            'linked_type'                => ['required', 'in:tender,price_quote,project'],
            'linked_id'                  => ['required', 'integer'],
            'items'                      => ['required', 'array', 'min:1'],
            'items.*.id'                 => ['nullable', 'integer', 'distinct'],
            'items.*.note_ids'           => ['nullable', 'array'],
            'items.*.note_ids.*'         => ['integer', 'exists:analysis_notes,id'],
            'items.*.shipping_currency_id' => ['nullable', 'exists:currencies,id'],
            'items.*.shipping_currency_rate' => ['nullable', 'numeric', 'min:0.0001', 'max:9999999999.9999', 'regex:/^\d+(\.\d{1,4})?$/'],
            'items.*.source_type'        => ['required', 'in:ciat,warehouse'],
            'items.*.ciat_discount_id'   => ['nullable', 'exists:ciat_discounts,id'],
            'items.*.material_id'        => ['nullable', 'exists:materials,id'],
            'items.*.ciat_model'         => ['nullable', 'string', 'max:100'],
            'items.*.quantity'           => ['required', 'numeric', 'min:0.001'],
            'items.*.list_price'         => ['required', 'numeric', 'min:0'],
            'items.*.item_currency_id'   => ['nullable', 'exists:currencies,id'],
            'items.*.item_currency_rate' => ['nullable', 'numeric', 'min:0.0001', 'max:9999999999.9999', 'regex:/^\d+(\.\d{1,4})?$/'],
            'items.*.profit_percent'     => ['required', 'numeric', 'min:0'],
            'items.*.shipping'           => ['nullable', 'numeric', 'min:0'],
        ]);

        // Each line's required fields depend on ITS OWN source_type — not expressible as a single
        // static rule once source_type lives per-item, so it's enforced here instead.
        $currencyRates = Currency::whereIn('id', collect($validated['items'])->flatMap(fn ($line) => [$line['item_currency_id'] ?? null, $line['shipping_currency_id'] ?? null])->filter())
            ->pluck('exchange_rate', 'id');

        foreach ($validated['items'] as $index => $item) {
            if ($item['source_type'] === 'ciat' && empty($item['ciat_discount_id'])) {
                throw ValidationException::withMessages(["items.{$index}.ciat_discount_id" => __('tenders.analysis_item_ciat_required')]);
            }
            if ($item['source_type'] === 'ciat' && empty($item['ciat_model'])) {
                throw ValidationException::withMessages(["items.{$index}.ciat_model" => __('tenders.analysis_item_ciat_model_required')]);
            }
            if ($item['source_type'] === 'warehouse' && empty($item['material_id'])) {
                throw ValidationException::withMessages(["items.{$index}.material_id" => __('tenders.analysis_item_material_required')]);
            }

            $currencyId = $item['item_currency_id'] ?? null;
            $rate = $currencyId ? (float) ($item['item_currency_rate'] ?? $currencyRates[$currencyId]) : null;
            if ($currencyId && $rate <= 0) {
                throw ValidationException::withMessages(["items.{$index}.item_currency_id" => __('tenders.analysis_item_currency_rate_invalid')]);
            }
            $validated['items'][$index]['item_currency_id'] = $currencyId ?: null;
            $validated['items'][$index]['item_currency_rate'] = $rate;

            $shippingId = $item['shipping_currency_id'] ?? null;
            $shippingRate = $shippingId ? (float) ($item['shipping_currency_rate'] ?? $currencyRates[$shippingId]) : null;
            if ($shippingId && $shippingRate <= 0) {
                throw ValidationException::withMessages(["items.{$index}.shipping_currency_id" => __('tenders.analysis_item_currency_rate_invalid')]);
            }
            $validated['items'][$index]['shipping_currency_id'] = $shippingId ?: null;
            $validated['items'][$index]['shipping_currency_rate'] = $shippingRate;
        }

        return $validated;
    }

    /** `linked_id` is only ever meaningful alongside a `linked_type` — otherwise always null, never a stray leftover id. */
    private function linkedFields(array $validated): array
    {
        return [
            'linked_type' => $validated['linked_type'] ?? null,
            'linked_id'   => ($validated['linked_type'] ?? null) ? $validated['linked_id'] : null,
        ];
    }

    private function syncItems(PriceAnalysis $analysis, array $items, float $jdRate, ?PriceAnalysis $archive = null): void
    {
        $existing = $analysis->items()->get()->keyBy('id');
        $oldIds = $existing->keys();
        if ($analysis->linked_type === 'tender') {
            $existing->load('x8');
        }
        $noteIds = collect($items)->flatMap(fn ($line) => $line['note_ids'] ?? [])->unique();
        $notes = AnalysisNote::whereIn('id', $noteIds)->get()->keyBy('id');

        foreach ($items as $item) {
            $line = empty($item['id']) ? $analysis->items()->make() : $existing->pull($item['id']);
            if (! $line) {
                throw ValidationException::withMessages(['items' => __('analyses.stale_item')]);
            }
            $savedNotes = collect($line->analysis_notes)->keyBy('id');
            $selection = collect($item['note_ids'] ?? [])->unique()->map(function ($id) use ($notes, $savedNotes) {
                if ($savedNotes->has($id)) {
                    return $savedNotes->get($id);
                }
                $note = $notes->get($id);
                if (! $note?->active) {
                    throw ValidationException::withMessages(['items' => __('analyses.stale_item')]);
                }
                return $note->only('id', 'number', 'title');
            })->values()->all();

            if ($item['source_type'] === 'warehouse') {
                $materialId       = $item['material_id'];
                $discountPercent  = 0.0;
                $minProfitPercent = 0.0;
                $ciatDiscountId   = null;
                $ciatModel        = null;
            } else {
                $discount         = CiatDiscount::findOrFail($item['ciat_discount_id']);
                $materialId       = $discount->material_id;
                $discountPercent  = (float) $discount->discount_percent;
                $minProfitPercent = (float) ($discount->min_profit_percent ?? 0);
                $ciatDiscountId   = $discount->id;
                $ciatModel        = $item['ciat_model'];
            }

            if ($line->relationLoaded('x8') && $line->x8) {
                if ($line->material_id != $materialId || $line->ciat_discount_id != $ciatDiscountId || $line->ciat_model !== $ciatModel) {
                    throw ValidationException::withMessages(['items' => __('x8.linked_item')]);
                }
            }
            $computed = PriceAnalysisItem::calculate(
                (float) $item['list_price'],
                $discountPercent,
                $minProfitPercent,
                (float) $item['profit_percent'],
                (float) $item['quantity'],
                ! $item['item_currency_id'] || $item['item_currency_id'] == $analysis->currency_id
                    ? $jdRate : $item['item_currency_rate'],
            );

            $shipping = round((float) ($item['shipping'] ?? 0), 3);
            $sameCurrency = ! $item['shipping_currency_id'] || $item['shipping_currency_id'] == $analysis->currency_id;
            $shippingJd = $shipping * ($sameCurrency ? $jdRate : $item['shipping_currency_rate']);

            $line->fill([
                'source_type'        => $item['source_type'],
                'ciat_discount_id'   => $ciatDiscountId,
                'material_id'        => $materialId,
                'ciat_model'         => $ciatModel,
                'quantity'           => $item['quantity'],
                'list_price'         => $item['list_price'],
                'item_currency_id'   => $item['item_currency_id'],
                'item_currency_rate' => $item['item_currency_rate'],
                'discount_percent'   => $discountPercent,
                'min_profit_percent' => $minProfitPercent,
                'profit_percent'     => $item['profit_percent'],
                'shipping'           => round($shippingJd, 3),
                'shipping_in_currency' => $sameCurrency ? $shipping : round($shippingJd / $jdRate, 3),
                'shipping_currency_id' => $item['shipping_currency_id'],
                'shipping_currency_rate' => $item['shipping_currency_rate'],
                'shipping_amount'    => $shipping,
                'analysis_notes'     => $selection ?: null,
                ...$computed,
            ]);
            $line->save();
        }

        $archivedLines = $existing->isNotEmpty() && $archive?->linked_type === 'tender'
            ? $archive->items()->get() : null;
        foreach ($existing as $removed) {
            if ($archivedLines) {
                if ($removed->x8) {
                    throw ValidationException::withMessages(['items' => __('x8.linked_item')]);
                }
                // Point archived X8 records at the frozen version before the live line is removed.
                $frozen = $archivedLines->get($oldIds->search($removed->id));
                X8Item::where('price_analysis_item_id', $removed->id)->update(['price_analysis_item_id' => $frozen->id]);
            }
            $removed->delete();
        }
    }
}
