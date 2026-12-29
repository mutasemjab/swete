<?php

namespace App\Http\Controllers\Tenders;

use App\Http\Controllers\ModuleController;
use App\Models\Branch;
use App\Models\Currency;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\InvoiceType;
use App\Models\MaintenanceReport;
use App\Models\Material;
use App\Models\MaterialCategory;
use App\Models\MaterialStock;
use App\Models\PriceAnalysis;
use App\Models\PriceQuote;
use App\Models\PriceQuoteInstallment;
use App\Models\PriceQuoteItem;
use App\Models\QuoteDeliveryTerm;
use App\Models\QuoteDiscountLimit;
use App\Models\QuoteSupplyScope;
use App\Models\Tender;
use App\Models\Unit;
use App\Models\User;
use App\Support\BackNavigation;
use App\Support\QuoteDocument;
use App\Support\QuoteWordDocument;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PriceQuoteController extends ModuleController
{
    // Price Quotes is now its own standalone module (see config/modules.php's 'quotations' key) —
    // no longer shared/linked from the Tenders or Maintenance sidebars, so this just reports its
    // own module like every other controller. (A session-based multi-module trick used to live
    // here when Price Quotes really was reachable from two different sidebars; that's no longer
    // the case, so the simpler static value is correct again.)
    protected string $module = 'quotations';

    public function index(Request $request)
    {
        // Archived/old versions don't clutter the main list — see PriceQuote::archiveCurrentVersion().
        $query = PriceQuote::with(['customer', 'tender', 'assignee', 'invoice', 'customerVersion', 'acceptedVersion'])->where('is_current', true);

        if ($request->filled('customer_id')) {
            $query->where('customer_id', $request->input('customer_id'));
        }

        if ($request->filled('assigned_to')) {
            $query->where('assigned_to', $request->input('assigned_to'));
        }

        $priceQuotes = $query->latest()->paginate(20)->withQueryString();

        return $this->moduleView('tenders.price-quotes.index', [
            'priceQuotes' => $priceQuotes,
            'customers'   => Customer::where('status', true)->orderBy('name')->get(),
            'employees'   => User::where('status', true)->orderBy('name')->get(),
        ]);
    }

    public function create(Request $request)
    {
        $tender = $request->filled('tender_id') ? Tender::find($request->input('tender_id')) : null;
        $report = $request->filled('report_id')
            ? MaintenanceReport::with('materials.material', 'requestedMaterials.material')->find($request->input('report_id'))
            : null;

        return $this->moduleView('tenders.price-quotes.create', [
            ...$this->formOptions(),
            ...$this->historyData(null, $tender),
            'priceQuote'        => null,
            'tender'            => $tender,
            'report'            => $report,
            'seedInstallments'  => [['description' => '', 'percentage' => '']],
        ]);
    }

    public function store(Request $request)
    {
        $request->validate(['report_id' => ['nullable', 'exists:maintenance_reports,id']]);

        $validated = $this->validated($request);

        $priceQuote = DB::transaction(function () use ($request, $validated) {
            $tender = ($validated['tender_id'] ?? null) ? Tender::find($validated['tender_id']) : null;
            $tenderSequence = $tender
                ? (int) PriceQuote::where('tender_id', $tender->id)->max('tender_sequence') + 1
                : null;

            $priceQuote = PriceQuote::create([
                ...$validated,
                'number'          => PriceQuote::nextNumber($tender, $tenderSequence ?? 1),
                'status'          => 'draft',
                'tender_sequence' => $tenderSequence,
                'created_by' => $request->user()->id,
            ]);

            $this->syncItems($priceQuote, $validated['items']);
            $this->syncInstallments($priceQuote, $validated['installments'] ?? []);

            if ($request->filled('report_id')) {
                MaintenanceReport::where('id', $request->input('report_id'))->update(['price_quote_id' => $priceQuote->id]);
            }
            return $priceQuote;
        });

        return redirect()->route('price-quotes.show', [$priceQuote, 'back' => $request->input('back')])
            ->with('success', __('tenders.quote_added'));
    }

    public function show(Request $request, PriceQuote $priceQuote)
    {
        $priceQuote->load([
            'customer', 'tender', 'creator', 'branch', 'currency', 'supplyScope', 'deliveryTerm',
            'items.material', 'items.unit', 'items.itemCurrency', 'assignee', 'invoice', 'installments', 'versions', 'root',
            'siblingOptions.currency', 'siblingOptions.acceptedVersion', 'customerVersion', 'acceptedVersion',
        ]);

        $liveQuote = $priceQuote->is_current ? $priceQuote : $priceQuote->root;
        $liveQuote->loadMissing(['versions', 'customerVersion', 'acceptedVersion']);

        $backUrl = BackNavigation::url();

        return $this->moduleView('tenders.price-quotes.show', compact('priceQuote', 'liveQuote', 'backUrl'));
    }

    public function customerSelection(Request $request, PriceQuote $priceQuote)
    {
        abort_unless($priceQuote->is_current, 404);
        $values = $request->validate([
            'version_number' => ['required', 'string', 'max:255'],
            'selection' => ['required', 'in:send,accept,clear_accept'],
        ]);
        DB::transaction(function () use ($request, $priceQuote, $values) {
            // Lock the whole option family in a fixed order, including when switching choices.
            $family = PriceQuote::where('is_current', true)
                ->where(fn ($q) => $priceQuote->option_group
                    ? $q->where('option_group', $priceQuote->option_group) : $q->whereKey($priceQuote->id))
                ->orderBy('id')->lockForUpdate()->get();
            $live = $family->firstWhere('id', $priceQuote->id);
            abort_unless($live, 404);
            $version = PriceQuote::where('number', $values['version_number'])
                ->where(fn ($q) => $q->whereKey($live->id)->orWhere('root_id', $live->id))->first();
            if (! $version || (int) $version->customer_id !== (int) $live->customer_id
                || (int) $version->tender_id !== (int) $live->tender_id) {
                throw ValidationException::withMessages(['version_number' => __('quotations.invalid_version')]);
            }
            if ($values['selection'] === 'send') {
                $live->update(['customer_version_id' => $version->id]);
            } else {
                foreach ($family as $option) {
                    if ($option->invoice_id || $option->isLocked() || $option->hasPendingVariationOrder()
                        || ($option->acceptedVersion && ($option->acceptedVersion->isLocked() || $option->acceptedVersion->hasPendingVariationOrder()))) {
                        throw ValidationException::withMessages(['version_number' => __('quotations.choice_locked')]);
                    }
                }
                foreach ($family as $option) {
                    $option->update(['accepted_version_id' => $values['selection'] === 'accept' && $option->id === $live->id ? $version->id : null]);
                }
            }

            if ($values['selection'] === 'accept') {
                // This quote may be the one a maintenance report's requested-materials list was
                // priced from — now that the customer has accepted it, the release gate may be
                // ready to fire (see MaintenanceReport::releaseRequestedMaterialsIfReady()).
                MaintenanceReport::where('price_quote_id', $live->id)
                    ->where('requested_materials_approval_status', 'approved')
                    ->get()
                    ->each(fn ($report) => $report->releaseRequestedMaterialsIfReady($request->user()));
            }
        });

        return redirect()->route('price-quotes.show', $priceQuote)->with('success', __('quotations.selection_saved'));
    }

    public function edit(Request $request, PriceQuote $priceQuote)
    {
        // A frozen historical version is read-only — only the live quote can be edited.
        abort_unless($priceQuote->is_current, 404);

        $priceQuote->load(['items', 'installments']);

        $seedInstallments = $priceQuote->installments->map(fn ($i) => [
            'description' => $i->description ?? '',
            'percentage'  => (string) $i->percentage,
        ])->toArray();

        if (empty($seedInstallments)) {
            $seedInstallments = [['description' => '', 'percentage' => '']];
        }

        $backUrl = BackNavigation::url([$priceQuote], 'price-quotes.show');

        return $this->moduleView('tenders.price-quotes.edit', [
            ...$this->formOptions(),
            ...$this->historyData($priceQuote),
            'priceQuote'       => $priceQuote,
            'tender'           => $priceQuote->tender,
            'seedInstallments' => $seedInstallments,
            'backUrl'          => $backUrl,
        ]);
    }

    public function update(Request $request, PriceQuote $priceQuote)
    {
        abort_unless($priceQuote->is_current, 404);
        // Once this exact quote has become a project's own origin, or an approved Variation Order,
        // it's permanently frozen — any further change must go through a brand-new quote instead.
        abort_unless(! $priceQuote->isLocked(), 403);

        $validated = $this->validated($request);

        // The tender picker is now freely editable here too — if it actually changed, this quote's
        // sequence number needs recomputing against its NEW tender (or cleared if detached).
        if ((int) ($validated['tender_id'] ?? null) !== (int) $priceQuote->tender_id) {
            $validated['tender_sequence'] = ($validated['tender_id'] ?? null)
                ? (int) PriceQuote::where('tender_id', $validated['tender_id'])->max('tender_sequence') + 1
                : null;
        }

        // Freeze the pre-edit state into a new read-only row before touching anything — this also
        // moves the live row (this one, same id) forward onto its next revision number itself.
        DB::transaction(function () use ($priceQuote, $validated) {
            $priceQuote = PriceQuote::whereKey($priceQuote->id)->lockForUpdate()->firstOrFail();
            if (($priceQuote->option_group || $priceQuote->customer_version_id || $priceQuote->accepted_version_id)
                && ((int) $validated['customer_id'] !== (int) $priceQuote->customer_id
                    || (int) ($validated['tender_id'] ?? null) !== (int) $priceQuote->tender_id)) {
                throw ValidationException::withMessages(['customer_id' => __('quotations.customer_locked')]);
            }
            abort_unless(! $priceQuote->isLocked(), 403);
            $priceQuote->archiveCurrentVersion();
            $priceQuote->update($validated);
            $this->syncItems($priceQuote, $validated['items']);
            $this->syncInstallments($priceQuote, $validated['installments'] ?? []);
        });

        return redirect()->route('price-quotes.show', [$priceQuote, 'back' => $request->input('back')])
            ->with('success', __('tenders.quote_updated'));
    }

    /**
     * Standalone A4 document with flowing pages and repeated item headers — deliberately not wrapped in the app shell.
     * `?lang=ar|en` prints in that language regardless of the viewer's own session locale (scoped
     * to this one request/render only — never persisted, never affects anything else).
     */
    public function printDocument(Request $request, PriceQuote $priceQuote)
    {
        $this->prepareDocument($request, $priceQuote);

        return view('tenders.price-quotes.print', ['priceQuote' => $priceQuote, 'doc' => new QuoteDocument($priceQuote)]);
    }

    public function wordDocument(Request $request, PriceQuote $priceQuote, QuoteWordDocument $word)
    {
        $this->prepareDocument($request, $priceQuote);
        $file = $word->create(new QuoteDocument($priceQuote));

        return response()->download($file, $priceQuote->number.'-'.app()->getLocale().'.docx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        ])->deleteFileAfterSend(true);
    }

    private function prepareDocument(Request $request, PriceQuote $priceQuote): void
    {
        if (in_array($request->query('lang'), ['ar', 'en'], true)) {
            app()->setLocale($request->query('lang'));
        }

        $priceQuote->load([
            'branch', 'currency', 'customer', 'tender', 'creator', 'supplyScope', 'deliveryTerm',
            'items.material', 'items.unit', 'items.itemCurrency', 'installments', 'root',
        ]);
    }

    /** Bulk-hand a batch of quotes to one employee, who will see them as pending conversion. */
    public function assign(Request $request)
    {
        $validated = $request->validate([
            'quote_ids'   => ['required', 'array', 'min:1'],
            'quote_ids.*' => ['exists:price_quotes,id'],
            'assigned_to' => ['required', 'exists:users,id'],
        ]);

        // Defensive re-filter: a stale checkbox selection shouldn't reassign an already-invoiced quote.
        $updated = PriceQuote::whereIn('id', $validated['quote_ids'])
            ->whereNull('invoice_id')
            ->where('is_current', true)
            ->update(['assigned_to' => $validated['assigned_to']]);

        return back()->with('success', __('tenders.quote_sent_to_employee', ['count' => $updated]));
    }

    /** One-click: turn this quote into a draft sales invoice. The employee it was sent to, or any accountant, may do this. */
    public function convertToInvoice(Request $request, PriceQuote $priceQuote)
    {
        abort_unless($priceQuote->is_current, 404);
        abort_unless(
            $priceQuote->assigned_to === $request->user()->id || $request->user()->can('accounting.invoices.create'),
            403,
            __('tenders.quote_convert_unauthorized')
        );

        return DB::transaction(function () use ($request, $priceQuote) {
            $priceQuote = PriceQuote::whereKey($priceQuote->id)->lockForUpdate()->firstOrFail();
            if ($priceQuote->invoice_id) {
                return back()->with('error', __('tenders.quote_already_converted'));
            }

            $source = $priceQuote->conversionVersion()->load(['items.material', 'items.itemCurrency', 'currency']);

            $type = InvoiceType::where('party_type', 'customer')->where('status', true)->first();

            if (! $type) {
                return back()->with('error', __('tenders.quote_no_invoice_type'));
            }

            $invoice = Invoice::create([
                'invoice_type_id' => $type->id,
                'party_type'      => 'customer',
                'party_id'        => $source->customer_id,
                'number'          => Invoice::nextNumber($type),
                'date'            => now()->toDateString(),
                'currency_id'     => $source->currency_id,
                'notes'           => __('tenders.quote_convert_invoice_note', ['number' => $source->number]),
                'status'          => 'draft',
                'created_by'      => $request->user()->id,
            ]);

            foreach ($source->items as $item) {
                $description = implode(' ', $item->descriptionLines());

                if ($item->notes) {
                    $description .= ' (' . implode(', ', $item->notes) . ')';
                }

                $invoice->items()->create([
                    'description' => $description,
                    'quantity'    => $item->quantity,
                    'unit_price'  => round($source->convertedUnitPrice($item), 3),
                    'total'       => round($item->quantity * round($source->convertedUnitPrice($item), 3), 3),
                ]);
            }

            if ($source->discount_amount > 0) {
                $invoice->items()->create([
                    'description' => __('tenders.quote_discount'),
                    'quantity'    => 1,
                    'unit_price'  => -$source->discount_amount,
                    'total'       => -$source->discount_amount,
                ]);
            }

            $invoice->recalculateTotals();
            $rounding = round((float) $source->total - (float) $invoice->total, 3);
            if ($rounding != 0) {
                $invoice->items()->create(['description' => __('quotations.rounding_adjustment'), 'quantity' => 1, 'unit_price' => $rounding, 'total' => $rounding]);
                $invoice->unsetRelation('items');
                $invoice->recalculateTotals();
            }

            $priceQuote->update(['invoice_id' => $invoice->id]);

            return redirect()->route('accounting.invoices.show', $invoice)
                ->with('success', __('tenders.quote_converted'));
        });
    }

    /**
     * Clones this quote (and its items/installments) into a brand-new, fully independent sibling
     * quote for the same customer — a different pricing option the customer can choose between.
     * Not a version/revision (see archiveCurrentVersion()): both stay live, editing one never
     * touches the other, they're just tagged with the same option_group so the show page can list
     * them together.
     */
    public function addOption(Request $request, PriceQuote $priceQuote)
    {
        abort_unless($priceQuote->is_current, 404);

        return DB::transaction(function () use ($request, $priceQuote) {
            $priceQuote = PriceQuote::whereKey($priceQuote->id)->lockForUpdate()->firstOrFail();
            if (! $priceQuote->option_group) {
                $priceQuote->update(['option_group' => (string) \Illuminate\Support\Str::uuid()]);
            }

            $tenderSequence = $priceQuote->tender_id
                ? (int) PriceQuote::where('tender_id', $priceQuote->tender_id)->max('tender_sequence') + 1
                : null;

            $option = PriceQuote::create([
                ...$priceQuote->only([
                    'tender_id', 'type', 'option_group', 'customer_id', 'date', 'branch_id', 'currency_id',
                    'validity_weeks', 'supply_scope_id', 'delivery_term_id', 'winching_included',
                    'sales_tax_included', 'customs_fees_included', 'include_boiler_note',
                    'additional_terms', 'notes', 'logo_slots', 'discount_type', 'discount_value', 'discount_amount', 'currency_rate',
                ]),
                'number'          => PriceQuote::nextNumber($priceQuote->tender, $tenderSequence ?? 1),
                'status'          => 'draft',
                'tender_sequence' => $tenderSequence,
                'created_by'      => $request->user()->id,
            ]);

            foreach ($priceQuote->items as $item) {
                $option->items()->create($item->only([
                    'material_id', 'ciat_model', 'unit_id', 'item_currency_id', 'item_currency_rate', 'quantity', 'unit_price', 'total', 'notes',
                ]));
            }

            foreach ($priceQuote->installments as $installment) {
                $option->installments()->create($installment->only(['description', 'percentage', 'sort_order']));
            }

            $option->recalculateTotals();

            return redirect()->route('price-quotes.edit', $option)
                ->with('success', __('tenders.quote_option_added'));
        });
    }

    private function formOptions(): array
    {
        return [
            'customers'      => Customer::where('status', true)->orderBy('name')->get(),
            'tenders'        => Tender::orderByDesc('created_at')->get(),
            // Deliberately NOT ->confirmed() here — a quote must still show its own draft
            // materials (quick-added before the tender was won) in the picker.
            'materials'      => Material::where('status', true)->orderBy('name')->get(),
            'branches'       => Branch::where('status', true)->orderBy('name')->get(),
            'currencies'     => Currency::where('status', true)->orderBy('name')->get(),
            'supplyScopes'   => QuoteSupplyScope::where('status', true)->orderBy('name')->get(),
            'deliveryTerms'  => QuoteDeliveryTerm::where('status', true)->orderBy('name')->get(),
            // For the "quick add material" modal on the items table.
            'materialCategories' => MaterialCategory::orderBy('name')->get(),
            'units'              => Unit::where('status', true)->orderBy('name')->get(),
            'discountLimit'      => QuoteDiscountLimit::current(),
        ];
    }

    /**
     * What the create/edit form needs to answer, live, while the user is picking a customer or a
     * material: quotes previously sent to this customer, this material's unit price on other
     * quotes, and how much of it is currently on hand across all warehouses.
     */
    private function historyData(?PriceQuote $current = null, ?Tender $tender = null): array
    {
        $quotesQuery = PriceQuote::with('currency')->orderByDesc('date');

        if ($current) {
            $quotesQuery->where('id', '!=', $current->id);
        }

        $customerQuoteHistory = $quotesQuery->get(['id', 'customer_id', 'number', 'date', 'total', 'currency_id'])
            ->groupBy('customer_id')
            ->map(fn ($quotes) => $quotes->take(8)->map(fn ($quote) => [
                'number'   => $quote->number,
                'date'     => $quote->date->format('Y-m-d'),
                'total'    => (float) $quote->total,
                'currency' => $quote->currency?->code,
                'url'      => route('price-quotes.show', $quote->id),
            ])->values());

        $itemsQuery = PriceQuoteItem::query()->with('priceQuote:id,number,date')->latest('id');

        if ($current) {
            $itemsQuery->where('price_quote_id', '!=', $current->id);
        }

        $materialPriceHistory = $itemsQuery->get(['id', 'price_quote_id', 'material_id', 'quantity', 'unit_price'])
            ->filter(fn ($item) => $item->priceQuote !== null)
            ->groupBy('material_id')
            ->map(fn ($items) => $items->sortByDesc(fn ($item) => $item->priceQuote->date)->take(8)->map(fn ($item) => [
                'number'     => $item->priceQuote->number,
                'date'       => $item->priceQuote->date->format('Y-m-d'),
                'quantity'   => (float) $item->quantity,
                'unit_price' => (float) $item->unit_price,
            ])->values());

        $materialStock = MaterialStock::selectRaw('material_id, SUM(quantity) as qty')
            ->groupBy('material_id')
            ->pluck('qty', 'material_id');

        // So a quote item can be added straight from a saved Price Analysis line: its per-unit price
        // is the analysis line's own subtotal (already quantity-extended) divided back out over its
        // quantity, so the line's shipping is spread evenly across each unit for the quote.
        // Scoped to THIS quote's own tender when there is one — an analysis made for a different
        // tender has nothing to do with this quote, so it's not offered there. A quote with no
        // tender at all (created standalone from the Quotations module, not from a tender's own
        // page) has nothing to scope by, so it falls back to the most recent analyses overall
        // instead of showing an empty picker — every analysis is tender-linked these days anyway,
        // this just doesn't narrow it down to one specific tender.
        $tenderId = $tender?->id ?? $current?->tender_id;

        $priceAnalysesQuery = PriceAnalysis::where('linked_type', 'tender')->where('is_current', true)->with('items.material')->latest();
        if ($tenderId) {
            $priceAnalysesQuery->where('linked_id', $tenderId);
        }
        $priceAnalyses = $priceAnalysesQuery->take(50)->get();

        $priceAnalyses = $priceAnalyses
            ->map(fn ($analysis) => [
                'id'     => $analysis->id,
                'number' => $analysis->number,
                'items'  => $analysis->items->map(fn ($item) => [
                    'material_id'   => $item->material_id,
                    'material_name' => $item->material?->localized_name,
                    'ciat_model'    => $item->ciat_model,
                    'notes'         => array_column($item->analysis_notes ?? [], 'title'),
                    'quantity'      => (float) $item->quantity,
                    'unit_price'    => (float) $item->quantity > 0
                        ? round((float) $item->subtotal / (float) $item->quantity, 3)
                        : (float) $item->subtotal,
                ])->values(),
            ])->values();

        return [
            'customerQuoteHistory' => $customerQuoteHistory,
            'materialPriceHistory' => $materialPriceHistory,
            'materialStock'        => $materialStock,
            'priceAnalyses'        => $priceAnalyses,
        ];
    }

    private function validated(Request $request): array
    {
        // A Service Call never belongs to a tender — strip it before validation runs, so a stale
        // hidden field left over from switching types can't fail the whole form with a tender error.
        if ($request->input('type') === 'service_call') {
            $request->merge(['tender_id' => null]);
        }

        $validated = $request->validate([
            'type'                      => ['required', 'in:quotation,service_call'],
            'tender_id'                => ['nullable', 'exists:tenders,id'],
            'customer_id'               => ['required', 'exists:customers,id'],
            'date'                      => ['required', 'date'],
            'branch_id'                 => ['required', 'exists:branches,id'],
            'currency_id'               => ['required', 'exists:currencies,id'],
            'validity_weeks'            => ['nullable', 'integer', 'min:1'],
            'supply_scope_id'           => ['nullable', 'exists:quote_supply_scopes,id'],
            'delivery_term_id'          => ['nullable', 'exists:quote_delivery_terms,id'],
            'winching_included'         => ['boolean'],
            'sales_tax_included'        => ['boolean'],
            'customs_fees_included'     => ['boolean'],
            'include_boiler_note'       => ['boolean'],
            'additional_terms'          => ['nullable', 'string'],
            'notes'                     => ['nullable', 'string'],
            'items'                          => ['required', 'array', 'min:1'],
            'items.*.material_id'            => ['required', 'exists:materials,id'],
            'logo_slots' => ['sometimes', 'array', 'min:1', 'max:3'],
            'logo_slots.*' => ['integer', 'distinct', 'between:1,3'],
            'items.*.ciat_model' => ['nullable', 'string', 'max:100'],
            'items.*.unit_id'                => ['required', 'exists:units,id'],
            'items.*.item_currency_id'       => ['nullable', 'exists:currencies,id'],
            'items.*.item_currency_rate'     => ['nullable', 'numeric', 'gt:0'],
            'items.*.quantity'               => ['required', 'numeric', 'min:0.001'],
            'items.*.unit_price'             => ['required', 'numeric', 'min:0'],
            'items.*.notes'                  => ['nullable', 'array'],
            'items.*.notes.*'                => ['nullable', 'string', 'max:500'],
            'installments'               => ['nullable', 'array'],
            'installments.*.description' => ['nullable', 'string', 'max:255'],
            'installments.*.percentage'  => ['required_with:installments.*', 'nullable', 'numeric', 'min:0', 'max:100'],
            'discount_type'             => ['required', 'in:amount,percent'],
            'discount_value'            => ['nullable', 'numeric', 'min:0', $request->input('discount_type') === 'percent' ? 'max:100' : 'max:999999999'],
        ]);

        if ($request->has('choose_logos') || isset($validated['logo_slots'])) {
            $paths = Branch::findOrFail($validated['branch_id'])->quoteLogoPaths();
            $slots = array_map('intval', $validated['logo_slots'] ?? []);
            if (($paths && ! $slots) || array_diff($slots, array_keys($paths))) {
                throw ValidationException::withMessages(['logo_slots' => __('quotations.logos_hint')]);
            }
            $validated['logo_slots'] = $slots ?: null;
        }

        $validated['discount_value'] = (float) ($validated['discount_value'] ?? 0);

        $quoteCurrencyRate = (float) (Currency::find($validated['currency_id'])?->exchange_rate ?? 1);
        if ($quoteCurrencyRate <= 0) {
            throw ValidationException::withMessages(['currency_id' => __('quotations.invalid_currency_rate')]);
        }
        $validated['currency_rate'] = $quoteCurrencyRate;
        foreach ($validated['items'] as &$item) {
            $item['item_currency_id'] = $item['item_currency_id'] ?? null;
            $item['item_currency_rate'] = $item['item_currency_id']
                ? ($item['item_currency_rate'] ?? (float) Currency::find($item['item_currency_id'])->exchange_rate) : null;
            if ($item['item_currency_id'] && $item['item_currency_rate'] <= 0) {
                throw ValidationException::withMessages(['items' => __('quotations.invalid_currency_rate')]);
            }
        }
        unset($item);

        $quoteCurrencyId = (int) $validated['currency_id'];
        $subtotal = collect($validated['items'])->sum(function ($item) use ($quoteCurrencyRate, $quoteCurrencyId) {
            $lineAmount = (float) $item['quantity'] * (float) $item['unit_price'];

            if (empty($item['item_currency_id']) || (int) $item['item_currency_id'] === $quoteCurrencyId) {
                return round($lineAmount, 3);
            }

            $itemRate = (float) ($item['item_currency_rate']
                ?? Currency::find($item['item_currency_id'])?->exchange_rate
                ?? 1);

            return round($lineAmount * $itemRate / $quoteCurrencyRate, 3);
        });

        if ($validated['discount_type'] === 'amount' && $validated['discount_value'] > $subtotal) {
            throw ValidationException::withMessages(['discount_value' => __('tenders.quote_discount_exceeds')]);
        }

        $limit = QuoteDiscountLimit::current();

        if ($validated['discount_type'] === 'percent' && $limit->max_discount_percent !== null
            && $validated['discount_value'] > (float) $limit->max_discount_percent) {
            throw ValidationException::withMessages(['discount_value' => __('tenders.quote_discount_over_limit_percent', [
                'limit' => (float) $limit->max_discount_percent,
            ])]);
        }

        if ($validated['discount_type'] === 'amount' && $limit->max_discount_amount !== null
            && $validated['discount_value'] > (float) $limit->max_discount_amount) {
            throw ValidationException::withMessages(['discount_value' => __('tenders.quote_discount_over_limit_amount', [
                'limit' => (float) $limit->max_discount_amount,
            ])]);
        }

        $validated['winching_included']     = $request->boolean('winching_included');
        $validated['sales_tax_included']    = $request->boolean('sales_tax_included');
        $validated['customs_fees_included'] = $request->boolean('customs_fees_included');
        $validated['include_boiler_note']   = $request->boolean('include_boiler_note');

        if (! empty($validated['installments'])
            && round(collect($validated['installments'])->sum('percentage'), 2) !== 100.0) {
            throw ValidationException::withMessages(['installments' => __('tenders.installments_must_total_100')]);
        }

        return $validated;
    }

    private function syncItems(PriceQuote $priceQuote, array $items): void
    {
        $priceQuote->items()->delete();

        foreach ($items as $item) {
            $notes = array_values(array_filter(array_map(fn ($note) => trim((string) $note), $item['notes'] ?? []), fn ($note) => $note !== ''));

            $priceQuote->items()->create([
                ...$item,
                'item_currency_id'   => $item['item_currency_id'] ?: null,
                'item_currency_rate' => isset($item['item_currency_id']) && $item['item_currency_id']
                    ? ($item['item_currency_rate'] ?? null)
                    : null,
                'notes' => $notes ?: null,
                'total' => $item['quantity'] * $item['unit_price'],
            ]);
        }

        $priceQuote->recalculateTotals();
    }

    private function syncInstallments(PriceQuote $priceQuote, array $installments): void
    {
        $priceQuote->installments()->delete();

        $sort = 0;
        foreach ($installments as $row) {
            $percentage = trim((string) ($row['percentage'] ?? ''));
            if ($percentage === '' || $percentage === null) {
                continue;
            }

            $priceQuote->installments()->create([
                'description' => $row['description'] ?? null,
                'percentage'  => $percentage,
                'sort_order'  => $sort++,
            ]);
        }
    }
}
