@php
    $analysis = $analysis ?? null;
    $tender = $tender ?? null;
    $tenders = $tenders ?? collect();
    // Defaults the branch picker to the main branch on a brand-new analysis — only when there's
    // nothing more specific to prefer already (an existing analysis's own branch, or old() input
    // from a failed save).
    $defaultBranch = $analysis?->branch_id ? null : $branches->firstWhere('is_main', true);
    // Same idea for the currency picker: default to the catalog's default currency (JOD) only on
    // a brand-new analysis — an existing analysis keeps whatever currency it was saved with.
    $defaultCurrency = $analysis?->currency_id ? null : $currencies->firstWhere('is_default', true);
    $defaultItemCurrency = $currencies->firstWhere('is_default', true);
    // old('items') must win on a validation-failure redisplay — otherwise every row the user typed
    // is silently lost and they have to start the whole item table over from scratch.
    $seedItems = collect(
        old('items') ?? (
            $analysis?->items->map(fn ($i) => [
                'id' => $i->id, 'note_numbers' => array_column($i->analysis_notes ?? [], 'number') ?: [''],
                'shipping_currency_id' => (string) ($i->shipping_currency_id ?? ''),
                'shipping_currency_rate' => $i->shipping_currency_rate,
                'source_type' => $i->source_type, 'ciat_discount_id' => $i->ciat_discount_id, 'material_id' => $i->material_id, 'ciat_model' => $i->ciat_model, 'quantity' => (float) $i->quantity,
                'list_price' => (float) $i->list_price, 'profit_percent' => (float) $i->profit_percent,
                'shipping' => $i->shipping_currency_id && $i->shipping_amount !== null ? (float) $i->shipping_amount : $i->amountsInCurrency((float) $analysis->jd_rate, $analysis->currency_id)['shipping'],
                'item_currency_id' => (string) ($i->item_currency_id ?? ''),
                'item_currency_rate' => $i->item_currency_rate !== null ? (float) $i->item_currency_rate : null,
            ])->values()
            ?? collect([['source_type' => 'ciat', 'ciat_discount_id' => '', 'material_id' => '', 'ciat_model' => '', 'quantity' => 1, 'list_price' => '', 'profit_percent' => '', 'shipping' => 0,
                'item_currency_id' => (string) ($defaultItemCurrency?->id ?? ''), 'item_currency_rate' => $defaultItemCurrency ? (float) $defaultItemCurrency->exchange_rate : null]])
        )
    )->map(fn ($item, $i) => array_merge(['note_numbers' => [''], 'shipping_currency_id' => '', 'shipping_currency_rate' => null, 'item_currency_id' => '', 'item_currency_rate' => null], $item, ['_key' => $i + 1]))->values();
@endphp
<div x-data="{
        branches: {{ $branches->map(fn ($b) => ['id' => $b->id, 'taxRate' => (float) $b->ciat_tax_rate, 'jdRate' => (float) $b->ciat_jd_rate])->values()->toJson() }},
        currencies: {{ $currencies->map(fn ($c) => ['id' => $c->id, 'rate' => (float) $c->exchange_rate, 'code' => $c->code])->values()->toJson() }},
        defaultItemCurrencyId: '{{ $defaultItemCurrency?->id }}',
        ciatDiscounts: {{ $ciatDiscounts->map(fn ($d) => ['id' => $d->id, 'label' => $d->label, 'discount' => (float) $d->discount_percent, 'minProfit' => (float) ($d->min_profit_percent ?? 0)])->values()->toJson() }},
        branchId: '{{ old('branch_id', $analysis?->branch_id ?? $defaultBranch?->id) }}',
        currencyId: '{{ old('currency_id', $analysis?->currency_id ?? $defaultCurrency?->id) }}',
        taxRate: {{ (float) old('tax_rate', $analysis?->tax_rate ?? $defaultBranch?->ciat_tax_rate ?? 16) }},
        jdRate: {{ (float) old('jd_rate', $analysis?->jd_rate ?? $defaultCurrency?->exchange_rate ?? $defaultBranch?->ciat_jd_rate ?? 0.82) }},
        withTax: {{ old('with_tax', $analysis?->with_tax) ? 'true' : 'false' }},
        onBranchChange() {
            const b = this.branches.find(x => String(x.id) === String(this.branchId));
            if (b) { this.taxRate = b.taxRate; }
        },
        onCurrencyChange() {
            const c = this.currencies.find(x => String(x.id) === String(this.currencyId));
            if (c) {
                const previousRate = Number(this.jdRate);
                if (previousRate > 0 && c.rate > 0) {
                    this.items.forEach(item => {
                        if (!item.shipping_currency_id && item.shipping !== '' && item.shipping !== null) {
                            item.shipping = Math.round(((parseFloat(item.shipping) || 0) * previousRate / c.rate + Number.EPSILON) * 1000) / 1000;
                        }
                    });
                }
                this.jdRate = c.rate;
            }
        },
        currencyFor(id) { return this.currencies.find(c => String(c.id) === String(id)); },
        get currencyCode() { return this.currencyFor(this.currencyId)?.code || ''; },
        onItemCurrencyChange(item) {
            item.item_currency_rate = item.item_currency_id ? (this.currencyFor(item.item_currency_id)?.rate ?? null) : null;
        },
        itemRate(item) {
            return item.item_currency_id
                ? Number(item.item_currency_rate ?? this.currencyFor(item.item_currency_id)?.rate ?? 0)
                : Number(this.jdRate);
        },
        // Both the ciat_discount_id and material_id selects for this row already exist in the DOM
        // (toggled with x-show, never torn down) and were select2-initialized once at page load —
        // window.initSelect2()'s own guard skips anything already initialized, so merely calling it
        // again would leave the newly-shown select stuck with whatever (possibly zero/wrong) width
        // it measured while still hidden. Destroy + reinit explicitly instead, so it's measured
        // fresh at the moment it actually becomes visible.
        onItemSourceChange(sourceSelectEl) {
            this.$nextTick(() => {
                const row = sourceSelectEl.closest('tr');
                $(row).find('.js-select2.select2-hidden-accessible').select2('destroy');
                window.initSelect2(row);
            });
        },
        // _key is a stable per-row identity for Alpine's x-for :key — NOT array index. Keying by
        // index broke the select2 widget bound to whichever row shifted position after a delete
        // (select2's own injected DOM stays bound to a position, not the row's actual data, once
        // the array reorders) — see memory for the full diagnosis. Every row, however it enters
        // the array, must get a fresh _key.
        // _keySeq must start past the highest _key already used by the seeded rows below —
        // starting at 0 made the first addItem() reuse _key 1, a duplicate x-for :key that broke
        // Alpine's DOM diffing (reading 'after' on an undefined node).
        _keySeq: {{ $seedItems->count() }},
        nextKey() { return ++this._keySeq; },
        items: {{ $seedItems->toJson() }},
        // Materials created via the quick-add modal mid-form — the modal's own x-data scope has no
        // access to this one, so it reaches us through a window event instead (see
        // components/material-quick-add-modal.blade.php). Needed so a row added with addItem()
        // after a quick-add can still select it (the static materials option list below was baked
        // at page load and doesn't know about it).
        quickAddedMaterials: [],
        addItem() { this.items.push({ source_type: 'ciat', ciat_discount_id: '', material_id: '', ciat_model: '', quantity: 1, list_price: '', profit_percent: '', shipping: 0, shipping_currency_id: '', shipping_currency_rate: null, note_numbers: [''], item_currency_id: this.defaultItemCurrencyId, item_currency_rate: this.currencyFor(this.defaultItemCurrencyId)?.rate ?? null, _key: this.nextKey() }); this.$nextTick(() => window.initSelect2()); },
        removeItem(i) { if (this.items.length > 1) this.items.splice(i, 1); },
        addNote(item) { item.note_numbers.push(''); },
        removeNote(item, i) { if (item.note_numbers.length > 1) item.note_numbers.splice(i, 1); },
        discountFor(item) {
            if (item.source_type === 'warehouse') return 0;
            const d = this.ciatDiscounts.find(x => String(x.id) === String(item.ciat_discount_id));
            return d ? d.discount : 0;
        },
        minProfitFor(item) {
            if (item.source_type === 'warehouse') return 0;
            const d = this.ciatDiscounts.find(x => String(x.id) === String(item.ciat_discount_id));
            return d ? d.minProfit : 0;
        },
        calc(item) {
            const discount = this.discountFor(item);
            const minProfit = this.minProfitFor(item);
            const qty = parseFloat(item.quantity) || 0;
            const listPrice = parseFloat(item.list_price) || 0;
            const profitPercent = Math.max(parseFloat(item.profit_percent) || 0, 0);
            const shipping = parseFloat(item.shipping) || 0;
            const round = n => Math.round((n + Number.EPSILON) * 1000) / 1000;
            const cost = round(listPrice * (1 - discount / 100) * (1 + minProfit / 100));
            const profit = round(cost * profitPercent / 100);
            const price = round(cost + profit);
            const sameCurrency = !item.item_currency_id || String(item.item_currency_id) === String(this.currencyId);
            const convertedPrice = sameCurrency ? price : (Number(this.jdRate) > 0 ? round(price * this.itemRate(item) / Number(this.jdRate)) : 0);
            const sameShipping = !item.shipping_currency_id || String(item.shipping_currency_id) === String(this.currencyId);
            const rate = item.shipping_currency_rate ?? this.currencyFor(item.shipping_currency_id)?.rate;
            const convertedShipping = sameShipping ? shipping : (this.jdRate > 0 ? round(shipping * rate / this.jdRate) : 0);
            return { discount, minProfit, cost, profit, totalProfit: round(profit * qty), price, convertedPrice, convertedShipping, subtotal: convertedPrice * qty + convertedShipping };
        },
        get subtotal() { return this.items.reduce((sum, item) => sum + this.calc(item).subtotal, 0); },
        get totalWithTax() { return Math.round((this.subtotal * (1 + (this.taxRate / 100)) + Number.EPSILON) * 1000) / 1000; },
        fmt(n) { return Number(n).toLocaleString('en-US', { minimumFractionDigits: 3, maximumFractionDigits: 3 }); },
      }"
      x-init="$nextTick(() => window.initSelect2())"
      x-on:material-quick-added.window="
        quickAddedMaterials.push($event.detail);
        let targetIndex;
        if (items.length === 1 && !items[0].material_id && !items[0].ciat_discount_id) {
            items[0].source_type = 'warehouse';
            items[0].material_id = String($event.detail.id);
            targetIndex = 0;
        } else {
            addItem();
            targetIndex = items.length - 1;
            items[targetIndex].source_type = 'warehouse';
            items[targetIndex].material_id = String($event.detail.id);
        }
        $nextTick(() => {
            window.initSelect2();
            const row = document.querySelectorAll('tbody tr')[targetIndex];
            if (row) { $(row).find('.js-select2.select2-hidden-accessible').select2('destroy'); window.initSelect2(row); }
        });
      ">

    <div class="card mb-5">
        <div class="card-header">
            <h3 class="font-bold text-slate-700 flex items-center gap-2">
                <i class="fa-solid fa-chart-line text-orange-500 text-sm"></i>
                {{ __('tenders.price_analyses_list') }}
            </h3>
        </div>
        {{--
            The analysis is linked to whatever entity it was created FROM (a tender's own "تحليل
            جديد" button) — never a manual picker on this form in THAT case. An analysis started
            from the module's own index instead has no such context, so it picks a tender manually
            right here — an analysis is always tender-linked, never created unlinked. Either way,
            once saved, the link is immutable: edit always shows it read-only, never re-pickable.
        --}}
        @php $linkedEntity = $tender ?? $analysis?->linked; @endphp
        @if($linkedEntity)
            <input type="hidden" name="linked_type" value="{{ $tender ? 'tender' : $analysis->linked_type }}">
            <input type="hidden" name="linked_id" value="{{ $linkedEntity->id }}">
            <div class="px-6 pt-5">
                <p class="text-sm text-slate-500">
                    @if($tender || $analysis->linked_type === 'tender')
                        <i class="fa-solid fa-gavel"></i>
                        {{ __('tenders.tender') }}: <span class="font-bold text-slate-700">{{ $linkedEntity->number }} — {{ $linkedEntity->localized_title }}</span>
                    @elseif($analysis->linked_type === 'project')
                        <i class="fa-solid fa-diagram-project"></i>
                        {{ __('tenders.project') }}: <span class="font-bold text-slate-700">{{ $linkedEntity->number }} — {{ $linkedEntity->localized_title }}</span>
                    @else
                        <i class="fa-solid fa-file-invoice"></i>
                        {{ __('tenders.quote_number') }}: <span class="font-bold text-slate-700">{{ $linkedEntity->number }}</span>
                    @endif
                </p>
            </div>
        @elseif(! $analysis)
            <input type="hidden" name="linked_type" value="tender">
            <div class="px-6 pt-5">
                <label class="form-label">{{ __('tenders.tender') }} <span class="text-rose-500">*</span></label>
                <select name="linked_id" class="js-select2 form-select w-full @error('linked_id') is-invalid @enderror" required>
                    <option value="">{{ __('app.select') }}</option>
                    @foreach($tenders as $t)
                        <option value="{{ $t->id }}" @selected(old('linked_id') == $t->id)>{{ $t->number }} — {{ $t->localized_title }}</option>
                    @endforeach
                </select>
                @error('linked_id')<p class="form-error"><i class="fa-solid fa-circle-exclamation"></i>{{ $message }}</p>@enderror
            </div>
        @endif
        <div class="px-6 py-5 grid grid-cols-1 sm:grid-cols-2 gap-5">
            <div>
                <label class="form-label">{{ __('tenders.analysis_branch') }} <span class="text-rose-500">*</span></label>
                <select name="branch_id" x-model="branchId" @change="onBranchChange()" class="js-select2 form-select @error('branch_id') is-invalid @enderror">
                    <option value="">{{ __('app.select') }}</option>
                    @foreach($branches as $branch)
                        <option value="{{ $branch->id }}" @selected(old('branch_id', $analysis?->branch_id ?? $defaultBranch?->id) == $branch->id)>{{ $branch->localized_name }}</option>
                    @endforeach
                </select>
                @error('branch_id')<p class="form-error"><i class="fa-solid fa-circle-exclamation"></i>{{ $message }}</p>@enderror
            </div>

            <div>
                <label class="form-label">{{ __('tenders.analysis_currency') }} <span class="text-rose-500">*</span></label>
                <select name="currency_id" x-model="currencyId" @change="onCurrencyChange()" class="js-select2 form-select @error('currency_id') is-invalid @enderror">
                    <option value="">{{ __('app.select') }}</option>
                    @foreach($currencies as $currency)
                        <option value="{{ $currency->id }}" @selected(old('currency_id', $analysis?->currency_id ?? $defaultCurrency?->id) == $currency->id)>{{ $currency->localized_name }} ({{ $currency->code }})</option>
                    @endforeach
                </select>
                @error('currency_id')<p class="form-error"><i class="fa-solid fa-circle-exclamation"></i>{{ $message }}</p>@enderror
            </div>

            <div>
                <label class="form-label">{{ __('tenders.analysis_jd_rate') }} <span class="text-rose-500">*</span></label>
                <input type="number" name="jd_rate" x-model="jdRate" step="0.0001" min="0.0001" dir="ltr"
                       class="form-input @error('jd_rate') is-invalid @enderror">
                <p class="text-xs text-slate-400 mt-1">{{ __('tenders.analysis_jd_rate_hint') }}</p>
                @error('jd_rate')<p class="form-error"><i class="fa-solid fa-circle-exclamation"></i>{{ $message }}</p>@enderror
            </div>

            <div class="flex items-center">
                <label class="relative inline-flex items-center cursor-pointer" dir="ltr">
                    <input type="hidden" name="with_tax" value="0">
                    <input type="checkbox" name="with_tax" value="1" x-model="withTax" class="sr-only peer">
                    <div class="w-11 h-6 bg-slate-200 peer-focus:ring-2 peer-focus:ring-indigo-400 rounded-full peer
                                peer-checked:bg-indigo-600 transition-all
                                after:content-[''] after:absolute after:top-0.5 after:start-[2px]
                                after:bg-white after:rounded-full after:h-5 after:w-5
                                after:transition-all peer-checked:after:translate-x-full"></div>
                    <span class="ms-3 text-sm font-semibold text-slate-700">{{ __('tenders.analysis_with_tax') }}</span>
                </label>
            </div>

            <div class="sm:col-span-2 flex flex-wrap items-center gap-4">
                <p class="text-xs text-slate-400" x-text="'{{ __('tenders.analysis_with_tax_hint_before') }}' + taxRate + '{{ __('tenders.analysis_with_tax_hint_after') }}'"></p>
            </div>

            <div class="sm:col-span-2">
                <label class="form-label">{{ __('tenders.analysis_notes') }}</label>
                <textarea name="notes" rows="2" class="form-input @error('notes') is-invalid @enderror">{{ old('notes', $analysis?->notes) }}</textarea>
                @error('notes')<p class="form-error"><i class="fa-solid fa-circle-exclamation"></i>{{ $message }}</p>@enderror
            </div>
        </div>
    </div>

    <div class="card mb-5">
        <div class="card-header">
            <h3 class="font-bold text-slate-700 flex items-center gap-2">
                <i class="fa-solid fa-list text-orange-500 text-sm"></i>
                {{ __('tenders.analysis_item_product') }}
            </h3>
            @include('components.material-quick-add-modal', [
                'targetSelector' => 'select[name$="[material_id]"]',
                'categories'     => $materialCategories,
                'units'          => $units,
                'label'          => __('warehouse.add_material_quick'),
            ])
            <button type="button" @click="addItem()" class="btn-secondary btn-sm">
                <i class="fa-solid fa-plus"></i>
                {{ __('accounting.invoice_add_item') }}
            </button>
            <a href="{{ route('analysis-notes.index') }}" target="_blank" class="btn-secondary btn-sm">
                <i class="fa-solid fa-note-sticky"></i>
                {{ __('analyses.manage_notes') }}
            </a>
        </div>
        {{--
            min-w on the table is load-bearing, not cosmetic: a `w-full` table in table-auto layout
            shrinks EVERY column proportionally to fit its container's 100% width, regardless of
            each <th>'s own w-* hint — the overflow-x-auto wrapper below never actually triggers a
            scrollbar because the table never exceeds the container in the first place. This was
            the real reason two earlier widening passes (bumping individual w-20→w-28→w-32) didn't
            fix the "fields too small to read" complaint — only forcing genuine overflow does.
        --}}
        <div class="overflow-x-auto">
            <table class="w-full min-w-[1900px]">
                <thead class="bg-slate-50 border-b border-slate-100">
                    <tr>
                        <th class="px-3 py-3 text-start text-xs font-black text-slate-500 uppercase tracking-wider w-32">{{ __('tenders.analysis_item_source') }}</th>
                        <th class="px-3 py-3 text-start text-xs font-black text-slate-500 uppercase tracking-wider">{{ __('tenders.analysis_item_product') }}</th>
                        <th class="px-3 py-3 text-start text-xs font-black text-slate-500 uppercase tracking-wider w-28">{{ __('tenders.ciat_model') }}</th>
                        <th class="px-3 py-3 text-start text-xs font-black text-slate-500 uppercase tracking-wider w-32">{{ __('tenders.analysis_item_quantity') }}</th>
                        <th class="px-3 py-3 text-start text-xs font-black text-slate-500 uppercase tracking-wider w-36">{{ __('tenders.analysis_item_list_price') }}</th>
                        <th class="px-3 py-3 text-start text-xs font-black text-slate-500 uppercase tracking-wider w-24">{{ __('tenders.analysis_item_cost') }}</th>
                        <th class="px-3 py-3 text-start text-xs font-black text-slate-500 uppercase tracking-wider w-32">{{ __('tenders.analysis_item_profit_percent') }}</th>
                        <th class="px-3 py-3 text-start text-xs font-black text-slate-500 uppercase tracking-wider w-24">{{ __('tenders.analysis_item_profit') }}</th>
                        <th class="px-3 py-3 text-start text-xs font-black text-slate-500 uppercase tracking-wider w-24">{{ __('tenders.analysis_item_total_profit') }}</th>
                        <th class="px-3 py-3 text-start text-xs font-black text-slate-500 uppercase tracking-wider w-24">{{ __('tenders.analysis_item_price') }}</th>
                        <th class="px-3 py-3 text-start text-xs font-black text-slate-500 uppercase tracking-wider w-24">{{ __('tenders.analysis_item_to_jd') }} <span x-text="currencyCode ? '(' + currencyCode + ')' : ''"></span></th>
                        <th class="px-3 py-3 text-start text-xs font-black text-slate-500 uppercase tracking-wider w-36">{{ __('tenders.analysis_item_shipping') }}</th>
                        <th class="px-3 py-3 text-start text-xs font-black text-slate-500 w-48">{{ __('analyses.notes') }}</th>
                        <th class="px-3 py-3 text-start text-xs font-black text-slate-500 uppercase tracking-wider w-24">{{ __('tenders.analysis_item_subtotal') }} <span x-text="currencyCode ? '(' + currencyCode + ')' : ''"></span></th>
                        <th class="px-3 py-3 w-10"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <template x-for="(item, index) in items" :key="item._key">
                        <tr>
                            <td class="px-3 py-2.5">
                                <input type="hidden" :name="`items[${index}][id]`" :value="item.id || ''">
                                <select :name="`items[${index}][source_type]`" x-model="item.source_type" @change="onItemSourceChange($event.target)" class="form-select !text-xs">
                                    <option value="ciat">{{ __('tenders.analysis_source_ciat') }}</option>
                                    <option value="warehouse">{{ __('tenders.analysis_source_warehouse') }}</option>
                                </select>
                            </td>
                            <td class="px-3 py-2.5">
                                {{-- Two PERSISTENT selects toggled with x-show, never torn down/recreated via x-if —
                                     select2 doesn't reliably re-measure a freshly (re)inserted element inside a
                                     table cell (a widget that's added/removed from the DOM on every toggle ends up
                                     rendered with the wrong width, visually breaking the row). The inactive
                                     select's value is simply ignored server-side (syncItems() branches on
                                     source_type already).
                                     x-show is on a wrapping <div>, NOT the <select> itself — select2 hides the
                                     raw <select> with its own CSS and renders the visible widget as a SIBLING
                                     .select2-container, which Alpine's x-show never touches if it's bound to the
                                     (already invisible) select alone; both widgets stayed visible together. --}}
                                <div x-show="item.source_type === 'ciat'">
                                    <select :name="`items[${index}][ciat_discount_id]`" x-model="item.ciat_discount_id" class="js-select2 form-select !text-xs" :required="item.source_type === 'ciat'">
                                        <option value="">{{ __('app.select') }}</option>
                                        @foreach($ciatDiscounts as $ciatDiscount)
                                            <option value="{{ $ciatDiscount->id }}">{{ $ciatDiscount->label }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div x-show="item.source_type === 'warehouse'">
                                    <select :name="`items[${index}][material_id]`" x-model="item.material_id" class="js-select2 form-select !text-xs" :required="item.source_type === 'warehouse'">
                                        <option value="">{{ __('app.select') }}</option>
                                        @foreach($materials as $material)
                                            <option value="{{ $material->id }}">{{ $material->localized_name }}</option>
                                        @endforeach
                                        <template x-for="m in quickAddedMaterials" :key="m.id">
                                            <option :value="String(m.id)" x-text="m.label"></option>
                                        </template>
                                    </select>
                                </div>
                            </td>
                            <td class="px-3 py-2.5">
                                <input type="text" x-show="item.source_type === 'ciat'" :name="`items[${index}][ciat_model]`" x-model="item.ciat_model"
                                       dir="ltr" class="form-input !text-xs" :required="item.source_type === 'ciat'">
                                <span x-show="item.source_type !== 'ciat'" class="text-slate-300 text-xs">—</span>
                            </td>
                            <td class="px-3 py-2.5">
                                <input type="number" :name="`items[${index}][quantity]`" x-model="item.quantity"
                                       step="0.001" min="0.001" dir="ltr" class="form-input" required>
                            </td>
                            <td class="px-3 py-2.5">
                                <input type="number" :name="`items[${index}][list_price]`" x-model="item.list_price"
                                       step="0.001" min="0" dir="ltr" class="form-input" required>
                                <input type="hidden" :name="`items[${index}][item_currency_rate]`" :value="item.item_currency_rate">
                                <select :name="`items[${index}][item_currency_id]`" x-model="item.item_currency_id"
                                        @change="onItemCurrencyChange(item)" aria-label="{{ __('tenders.analysis_item_currency') }}"
                                        class="form-select mt-1 !py-0.5 !text-xs w-full">
                                    <option value="" x-text="'{{ __('tenders.analysis_same_currency') }} (' + (currencyFor(currencyId)?.code || '...') + ')'"></option>
                                    @foreach($currencies as $currency)
                                        <option value="{{ $currency->id }}">{{ $currency->code }} — {{ $currency->localized_name }}</option>
                                    @endforeach
                                </select>
                                <p class="text-[11px] text-slate-400 mt-1" dir="ltr" x-show="(parseFloat(item.list_price) || 0) > 0 && Number(jdRate) > 0 && item.item_currency_id && String(item.item_currency_id) !== String(currencyId)">
                                    ≈ <span x-text="fmt(Number(jdRate) > 0 ? (parseFloat(item.list_price) || 0) * itemRate(item) / Number(jdRate) : 0)"></span> <span x-text="currencyCode"></span>
                                </p>
                            </td>
                            <td class="px-3 py-2.5 text-xs text-slate-600" dir="ltr" x-text="fmt(calc(item).cost)"></td>
                            <td class="px-3 py-2.5">
                                <div class="relative">
                                    <input type="number" :name="`items[${index}][profit_percent]`" x-model="item.profit_percent"
                                           step="0.01" min="0" dir="ltr" class="form-input !pe-6" required>
                                    <span class="absolute top-1/2 -translate-y-1/2 end-2 text-slate-400 text-xs">%</span>
                                </div>
                            </td>
                            <td class="px-3 py-2.5 text-xs text-slate-600" dir="ltr" x-text="fmt(calc(item).profit)"></td>
                            <td class="px-3 py-2.5 text-xs text-slate-600" dir="ltr" x-text="fmt(calc(item).totalProfit)"></td>
                            <td class="px-3 py-2.5 text-xs font-bold text-slate-700" dir="ltr" x-text="fmt(calc(item).price)"></td>
                            <td class="px-3 py-2.5 text-xs text-slate-600" dir="ltr" x-text="fmt(calc(item).convertedPrice)"></td>
                            <td class="px-3 py-2.5">
                                <input type="number" :name="`items[${index}][shipping]`" x-model="item.shipping"
                                       step="0.001" min="0" dir="ltr" class="form-input">
                                <input type="hidden" :name="`items[${index}][shipping_currency_rate]`" :value="item.shipping_currency_rate">
                                <select :name="`items[${index}][shipping_currency_id]`" x-model="item.shipping_currency_id"
                                        @change="item.shipping_currency_rate = currencyFor(item.shipping_currency_id)?.rate ?? null"
                                        aria-label="{{ __('analyses.shipping_currency') }}" class="form-select !text-xs mt-1">
                                    <option value="" x-text="'{{ __('tenders.analysis_same_currency') }} (' + currencyCode + ')'"></option>
                                    @foreach($currencies as $currency)
                                        <option value="{{ $currency->id }}">{{ $currency->code }} — {{ $currency->localized_name }}</option>
                                    @endforeach
                                </select>
                                <p class="text-xs text-slate-500 mt-1" dir="ltr" x-show="item.shipping_currency_id && String(item.shipping_currency_id) !== String(currencyId)"
                                   x-text="'≈ ' + fmt(calc(item).convertedShipping) + ' ' + currencyCode"></p>
                            </td>
                            <td class="px-3 py-2.5" style="min-width: 9rem">
                                <div class="space-y-1.5">
                                    <template x-for="(noteNumber, noteIndex) in item.note_numbers" :key="noteIndex">
                                        <div class="flex items-center gap-1">
                                            <input type="text" :name="`items[${index}][note_numbers][]`" x-model="item.note_numbers[noteIndex]"
                                                   dir="ltr" class="form-input !text-xs" placeholder="{{ __('analyses.note_number') }}">
                                            <button type="button" x-show="item.note_numbers.length > 1" @click="removeNote(item, noteIndex)"
                                                    class="p-1 text-slate-400 hover:text-rose-600 flex-shrink-0">
                                                <i class="fa-solid fa-xmark text-xs"></i>
                                            </button>
                                        </div>
                                    </template>
                                </div>
                                <button type="button" @click="addNote(item)" class="text-xs text-teal-700 font-semibold mt-1.5">
                                    <i class="fa-solid fa-plus"></i> {{ __('analyses.add_note') }}
                                </button>
                            </td>
                            <td class="px-3 py-2.5 text-xs font-bold text-orange-700" dir="ltr" x-text="fmt(calc(item).subtotal)"></td>
                            <td class="px-3 py-2.5 text-center">
                                <button type="button" @click="removeItem(index)" title="{{ __('accounting.invoice_remove_item') }}"
                                        class="p-1.5 text-slate-400 hover:text-rose-600 hover:bg-rose-50 rounded-lg transition-all">
                                    <i class="fa-solid fa-trash text-sm"></i>
                                </button>
                            </td>
                        </tr>
                    </template>
                </tbody>
            </table>
        </div>
        @error('items')<p class="form-error px-5 py-3"><i class="fa-solid fa-circle-exclamation"></i>{{ $message }}</p>@enderror
        @foreach($errors->get('items.*') as $messages)
            @foreach($messages as $message)<p class="form-error px-5 py-1">{{ $message }}</p>@endforeach
        @endforeach
    </div>

    <div class="flex justify-end mb-5">
        <div class="card px-6 py-5 w-full sm:w-96">
            <dl class="space-y-2 text-sm">
                <div class="flex justify-between">
                    <dt class="text-slate-500 font-medium">{{ __('tenders.analysis_item_subtotal') }}</dt>
                    <dd class="font-bold text-slate-800" dir="ltr" x-text="fmt(subtotal) + ' ' + currencyCode"></dd>
                </div>
                <div class="flex justify-between" x-show="withTax">
                    <dt class="text-slate-700 font-bold">{{ __('tenders.analysis_total_with_tax') }}</dt>
                    <dd class="font-black text-lg text-orange-700" dir="ltr" x-text="fmt(totalWithTax) + ' ' + currencyCode"></dd>
                </div>
            </dl>
        </div>
    </div>
</div>
