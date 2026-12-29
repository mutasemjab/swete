@php
    $priceQuote      = $priceQuote ?? null;
    $report          = $report ?? null;
    $defaultCurrency = $currencies->firstWhere('is_default', true);
    $defaultCurrId   = (string) ($defaultCurrency?->id ?? '');
    $selectedBranch = old('branch_id', $priceQuote?->branch_id ?? $branches->first()?->id);
    $logoOptions = $branches->mapWithKeys(fn ($branch) => [
        $branch->id => array_map(fn ($path) => \App\Support\QuoteDocument::imageUrl($path), $branch->quoteLogoPaths()),
    ]);
    $selectedLogos = old('logo_slots', $priceQuote?->logo_slots ?? array_keys($logoOptions->get($selectedBranch, [])));
    $seedItems = collect(
        old('items') ?? (
            $priceQuote?->items->map(fn ($i) => [
                'material_id'        => $i->material_id,
                'ciat_model'         => $i->ciat_model,
                'unit_id'            => $i->unit_id,
                'item_currency_id'   => $i->item_currency_id ? (string) $i->item_currency_id : '',
                'item_currency_rate' => $i->item_currency_rate !== null ? (float) $i->item_currency_rate : null,
                'quantity'           => (float) $i->quantity,
                'unit_price'         => (float) $i->unit_price,
                'notes'              => $i->notes ?: [''],
            ])->values()
            // A report's requested materials (needing customer pricing before release) take
            // priority over its already-consumed materials, which nothing here bills for.
            ?? ($report && ($report->requestedMaterials->isNotEmpty() || $report->materials->isNotEmpty())
                ? ($report->requestedMaterials->isNotEmpty() ? $report->requestedMaterials : $report->materials)->map(fn ($m) => [
                'material_id'        => $m->material_id,
                'unit_id'            => $m->material?->unit_id,
                'item_currency_id'   => '',
                'item_currency_rate' => null,
                'quantity'           => (float) $m->quantity,
                'unit_price'         => 0,
                'notes'              => [''],
            ])->values() : null)
            ?? collect([[
                'material_id'        => '',
                'unit_id'            => '',
                'item_currency_id'   => $defaultCurrId,
                'item_currency_rate' => (float) ($defaultCurrency?->exchange_rate ?? 1),
                'quantity'           => '',
                'unit_price'         => '',
                'notes'              => [''],
            ]])
        )
    )->map(fn ($item, $i) => array_merge($item, ['_key' => $i + 1]))->values();
@endphp

{{-- PHP-generated data passed as a plain JS object so the Alpine component can reference it safely
     without encoding any JavaScript inside HTML attributes. --}}
<script>
window.__pqData = {
    items:            {{ Js::from($seedItems) }},
    logoOptions:      {{ Js::from($logoOptions) }},
    branchId:         {{ Js::from((string) $selectedBranch) }},
    logoSlots:        {{ Js::from(array_map('strval', (array) $selectedLogos)) }},
    keySeq:           {{ $seedItems->count() }},
    materialUnitIds:  {!! $materials->mapWithKeys(fn ($m) => [$m->id => $m->unit_id])->toJson() !!},
    currencies:       {!! $currencies->mapWithKeys(fn ($c) => [(string) $c->id => ['rate' => (float) $c->exchange_rate, 'code' => $c->code, 'is_default' => (bool) $c->is_default]])->toJson() !!},
    defaultCurrencyId: {!! json_encode($defaultCurrId) !!},
    quoteCurrencyId:  {!! json_encode((string) old('currency_id', $priceQuote?->currency_id ?? $defaultCurrency?->id ?? '')) !!},
    discountType:     {!! json_encode(old('discount_type', $priceQuote?->discount_type ?? 'amount')) !!},
    discountValue:    {{ (float) old('discount_value', $priceQuote?->discount_value ?? 0) }},
    customerId:       {!! json_encode((string) old('customer_id', $priceQuote?->customer_id ?? $tender?->party_id ?? $report?->customer_id ?? '')) !!},
    type:             {!! json_encode(old('type', $priceQuote?->type ?? 'quotation')) !!},
    customerHistory:  {!! $customerQuoteHistory->toJson() !!},
    materialHistory:  {!! $materialPriceHistory->toJson() !!},
    materialStock:    {!! $materialStock->toJson() !!},
    priceAnalyses:    {{ Js::from($priceAnalyses) }},
};
</script>

<div x-data="priceQuoteForm()"
     x-init="$nextTick(() => window.initSelect2())"
     @material-quick-added.window="handleMaterialQuickAdded($event)">

<div class="card mb-5">
    <div class="card-header">
        <h3 class="font-bold text-slate-700 flex items-center gap-2">
            <i class="fa-solid fa-file-invoice text-orange-500 text-sm"></i>
            {{ __('tenders.price_quote') }}
        </h3>
    </div>
    <div class="px-6 py-5 grid grid-cols-1 sm:grid-cols-2 gap-5">
        <div class="sm:col-span-2">
            <label class="form-label">{{ __('tenders.quote_type') }}</label>
            <select name="type" x-model="type" class="form-select @error('type') is-invalid @enderror">
                <option value="quotation">{{ __('tenders.quote_type_quotation') }}</option>
                <option value="service_call">{{ __('tenders.quote_type_service_call') }}</option>
            </select>
            @error('type')<p class="form-error"><i class="fa-solid fa-circle-exclamation"></i>{{ $message }}</p>@enderror
        </div>

        <div class="sm:col-span-2" x-show="type !== 'service_call'" x-cloak>
            <label class="form-label">{{ __('tenders.quote_tender') }}</label>
            <select name="tender_id" class="js-select2 form-select @error('tender_id') is-invalid @enderror">
                <option value="">{{ __('app.select') }}</option>
                @foreach($tenders as $t)
                    <option value="{{ $t->id }}" @selected(old('tender_id', $priceQuote?->tender_id ?? $tender?->id) == $t->id)>{{ $t->number }} — {{ $t->localized_title }}</option>
                @endforeach
            </select>
            @error('tender_id')<p class="form-error"><i class="fa-solid fa-circle-exclamation"></i>{{ $message }}</p>@enderror
        </div>

        <div>
            <label class="form-label">{{ __('accounting.customer') }} <span class="text-rose-500">*</span></label>
            <div class="flex items-start gap-2">
                <div class="flex-1">
                    <select id="quote_customer_id" name="customer_id" x-model="customerId" class="js-select2 form-select @error('customer_id') is-invalid @enderror">
                        <option value="">{{ __('app.select') }}</option>
                        @foreach($customers as $customer)
                            <option value="{{ $customer->id }}" @selected(old('customer_id', $priceQuote?->customer_id ?? $tender?->party_id ?? $report?->customer_id) == $customer->id)>{{ $customer->localized_name }} ({{ $customer->code }})</option>
                        @endforeach
                    </select>
                    @error('customer_id')<p class="form-error"><i class="fa-solid fa-circle-exclamation"></i>{{ $message }}</p>@enderror
                </div>
                @include('components.customer-quick-add-modal', [
                    'targetSelector' => '#quote_customer_id',
                    'label'          => __('accounting.add_customer_quick'),
                ])
            </div>
        </div>

        <div class="sm:col-span-2" x-show="customerId" x-cloak>
            <div class="bg-slate-50 border border-slate-100 rounded-xl px-4 py-3">
                <p class="text-xs font-bold text-slate-500 mb-2">
                    <i class="fa-solid fa-clock-rotate-left"></i>
                    {{ __('tenders.quote_customer_history') }}
                </p>
                <template x-if="customerHistoryList.length === 0">
                    <p class="text-xs text-slate-400">{{ __('tenders.quote_customer_history_empty') }}</p>
                </template>
                <ul class="space-y-1">
                    <template x-for="q in customerHistoryList" :key="q.number">
                        <li class="flex items-center justify-between text-xs">
                            <a :href="q.url" target="_blank" class="text-indigo-600 hover:underline font-mono font-bold" x-text="q.number"></a>
                            <span class="text-slate-500" dir="ltr" x-text="q.date"></span>
                            <span class="font-bold text-slate-700" dir="ltr" x-text="fmt(q.total) + ' ' + (q.currency || '')"></span>
                        </li>
                    </template>
                </ul>
            </div>
        </div>

        <div>
            <label class="form-label">{{ __('tenders.quote_date') }} <span class="text-rose-500">*</span></label>
            <input type="date" name="date" value="{{ old('date', $priceQuote?->date?->toDateString() ?? now()->toDateString()) }}"
                   class="form-input @error('date') is-invalid @enderror">
            @error('date')<p class="form-error"><i class="fa-solid fa-circle-exclamation"></i>{{ $message }}</p>@enderror
        </div>

        <div>
            <label class="form-label">{{ __('external_purchases.request_branch') }} <span class="text-rose-500">*</span></label>
            <select name="branch_id" @change="changeBranch($event.target.value)" class="js-select2 form-select @error('branch_id') is-invalid @enderror">
                <option value="">{{ __('app.select') }}</option>
                @foreach($branches as $branch)
                    <option value="{{ $branch->id }}" @selected(old('branch_id', $priceQuote?->branch_id ?? $branches->first()?->id) == $branch->id)>{{ $branch->localized_name }}</option>
                @endforeach
            </select>
            <input type="hidden" name="choose_logos" value="1">
            <div x-show="Object.keys(logoOptions[branchId] || {}).length" class="mt-3 rounded-xl border border-slate-200 p-3">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-sm font-bold">{{ __('quotations.logos') }}</span>
                    <button type="button" @click="selectAllLogos()" class="text-xs font-bold text-indigo-600">{{ __('quotations.all_logos') }}</button>
                </div>
                <div class="flex flex-wrap gap-2 mt-2">
                    <template x-for="(src, slot) in (logoOptions[branchId] || {})" :key="branchId + '-' + slot">
                        <label class="flex items-center gap-2 border rounded-lg p-2 cursor-pointer" :class="logoSlots.includes(String(slot)) ? 'border-indigo-500 bg-indigo-50' : 'border-slate-200'">
                            <input type="checkbox" name="logo_slots[]" :value="String(slot)" x-model="logoSlots" :aria-label="'{{ __('settings.branch_quote_header_image') }} ' + slot">
                            <img :src="src" alt="" style="width:80px;height:40px;object-fit:contain">
                        </label>
                    </template>
                </div>
                <p class="text-xs text-slate-500 mt-2">{{ __('quotations.logos_hint') }}</p>
            </div>
            @error('logo_slots')<p class="form-error">{{ $message }}</p>@enderror
            @error('branch_id')<p class="form-error"><i class="fa-solid fa-circle-exclamation"></i>{{ $message }}</p>@enderror
        </div>

        <div>
            <label class="form-label">{{ __('tenders.tender_currency') }} <span class="text-rose-500">*</span></label>
            <select name="currency_id"
                    @change="quoteCurrencyId = $event.target.value"
                    class="js-select2 form-select @error('currency_id') is-invalid @enderror">
                <option value="">{{ __('app.select') }}</option>
                @foreach($currencies as $currency)
                    <option value="{{ $currency->id }}" @selected(old('currency_id', $priceQuote?->currency_id ?? $currencies->firstWhere('is_default', true)?->id) == $currency->id)>{{ $currency->localized_name }} ({{ $currency->code }})</option>
                @endforeach
            </select>
            @error('currency_id')<p class="form-error"><i class="fa-solid fa-circle-exclamation"></i>{{ $message }}</p>@enderror
        </div>

        <div class="sm:col-span-2">
            <label class="form-label">{{ __('accounting.invoice_notes') }}</label>
            <textarea name="notes" rows="2" class="form-input @error('notes') is-invalid @enderror">{{ old('notes', $priceQuote?->notes) }}</textarea>
            @error('notes')<p class="form-error"><i class="fa-solid fa-circle-exclamation"></i>{{ $message }}</p>@enderror
        </div>
    </div>
</div>

<div class="card mb-5">
    <div class="card-header">
        <h3 class="font-bold text-slate-700 flex items-center gap-2">
            <i class="fa-solid fa-file-signature text-orange-500 text-sm"></i>
            {{ __('tenders.quote_commercial_terms') }}
        </h3>
    </div>
    <div class="px-6 py-5 grid grid-cols-1 sm:grid-cols-2 gap-5">
        <div>
            <label class="form-label">{{ __('tenders.quote_validity_weeks') }}</label>
            <input type="number" name="validity_weeks" value="{{ old('validity_weeks', $priceQuote?->validity_weeks ?? 1) }}"
                   min="1" dir="ltr" class="form-input @error('validity_weeks') is-invalid @enderror">
            @error('validity_weeks')<p class="form-error"><i class="fa-solid fa-circle-exclamation"></i>{{ $message }}</p>@enderror
        </div>

        <div>
            <label class="form-label">{{ __('tenders.quote_supply_scope') }}</label>
            <select name="supply_scope_id" class="js-select2 form-select @error('supply_scope_id') is-invalid @enderror">
                <option value="">{{ __('app.select') }}</option>
                @foreach($supplyScopes as $item)
                    <option value="{{ $item->id }}" @selected(old('supply_scope_id', $priceQuote?->supply_scope_id) == $item->id)>{{ $item->localized_name }}</option>
                @endforeach
            </select>
            @error('supply_scope_id')<p class="form-error"><i class="fa-solid fa-circle-exclamation"></i>{{ $message }}</p>@enderror
        </div>

        <div>
            <label class="form-label">{{ __('tenders.quote_delivery_term') }}</label>
            <select name="delivery_term_id" class="js-select2 form-select @error('delivery_term_id') is-invalid @enderror">
                <option value="">{{ __('app.select') }}</option>
                @foreach($deliveryTerms as $item)
                    <option value="{{ $item->id }}" @selected(old('delivery_term_id', $priceQuote?->delivery_term_id) == $item->id)>{{ $item->localized_name }}</option>
                @endforeach
            </select>
            @error('delivery_term_id')<p class="form-error"><i class="fa-solid fa-circle-exclamation"></i>{{ $message }}</p>@enderror
        </div>

        <div class="sm:col-span-2 flex flex-wrap items-center gap-6 py-1">
            <label class="relative inline-flex items-center cursor-pointer" dir="ltr">
                <input type="hidden" name="winching_included" value="0">
                <input type="checkbox" name="winching_included" value="1" class="sr-only peer" @checked(old('winching_included', $priceQuote?->winching_included))>
                <div class="w-11 h-6 bg-slate-200 peer-focus:ring-2 peer-focus:ring-indigo-400 rounded-full peer
                            peer-checked:bg-indigo-600 transition-all
                            after:content-[''] after:absolute after:top-0.5 after:start-[2px]
                            after:bg-white after:rounded-full after:h-5 after:w-5
                            after:transition-all peer-checked:after:translate-x-full"></div>
                <span class="ms-3 text-sm font-semibold text-slate-700">{{ __('tenders.quote_winching_included') }}</span>
            </label>

            <label class="relative inline-flex items-center cursor-pointer" dir="ltr">
                <input type="hidden" name="sales_tax_included" value="0">
                <input type="checkbox" name="sales_tax_included" value="1" class="sr-only peer" @checked(old('sales_tax_included', $priceQuote?->sales_tax_included))>
                <div class="w-11 h-6 bg-slate-200 peer-focus:ring-2 peer-focus:ring-indigo-400 rounded-full peer
                            peer-checked:bg-indigo-600 transition-all
                            after:content-[''] after:absolute after:top-0.5 after:start-[2px]
                            after:bg-white after:rounded-full after:h-5 after:w-5
                            after:transition-all peer-checked:after:translate-x-full"></div>
                <span class="ms-3 text-sm font-semibold text-slate-700">{{ __('tenders.quote_sales_tax_included') }}</span>
            </label>

            <label class="relative inline-flex items-center cursor-pointer" dir="ltr">
                <input type="hidden" name="customs_fees_included" value="0">
                <input type="checkbox" name="customs_fees_included" value="1" class="sr-only peer" @checked(old('customs_fees_included', $priceQuote?->customs_fees_included))>
                <div class="w-11 h-6 bg-slate-200 peer-focus:ring-2 peer-focus:ring-indigo-400 rounded-full peer
                            peer-checked:bg-indigo-600 transition-all
                            after:content-[''] after:absolute after:top-0.5 after:start-[2px]
                            after:bg-white after:rounded-full after:h-5 after:w-5
                            after:transition-all peer-checked:after:translate-x-full"></div>
                <span class="ms-3 text-sm font-semibold text-slate-700">{{ __('tenders.quote_customs_fees_included') }}</span>
            </label>
        </div>

        <div class="sm:col-span-2">
            <label class="form-label">{{ __('tenders.quote_additional_terms') }}</label>
            <p class="text-xs text-slate-400 mb-2">{{ __('tenders.quote_additional_terms_hint') }}</p>
            <textarea name="additional_terms" rows="3"
                      class="form-input @error('additional_terms') is-invalid @enderror">{{ old('additional_terms', $priceQuote?->additional_terms) }}</textarea>
            @error('additional_terms')<p class="form-error"><i class="fa-solid fa-circle-exclamation"></i>{{ $message }}</p>@enderror
        </div>
    </div>
</div>

<div class="card mb-5">
    <div class="card-header">
        <h3 class="font-bold text-slate-700 flex items-center gap-2">
            <i class="fa-solid fa-list text-orange-500 text-sm"></i>
            {{ __('tenders.quote_items') }}
        </h3>
        <div class="flex items-center gap-2">
            <button type="button" @click="showAnalysisPicker = true" class="btn-secondary btn-sm">
                <i class="fa-solid fa-chart-line"></i>
                {{ __('tenders.quote_choose_from_analysis') }}
            </button>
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
        </div>
    </div>
    <div class="overflow-x-auto">
        <table class="w-full">
            <thead class="bg-slate-50 border-b border-slate-100">
                <tr>
                    <th class="px-5 py-3 text-start text-xs font-black text-slate-500 uppercase tracking-wider">{{ __('warehouse.material') }}</th>
                    <th class="px-5 py-3 text-start text-xs font-black text-slate-500 uppercase tracking-wider w-28">{{ __('warehouse.voucher_item_quantity') }}</th>
                    <th class="px-5 py-3 text-start text-xs font-black text-slate-500 uppercase tracking-wider w-32">{{ __('tenders.quote_item_unit') }}</th>
                    <th class="px-5 py-3 text-start text-xs font-black text-slate-500 uppercase tracking-wider w-40">{{ __('accounting.invoice_item_unit_price') }}</th>
                    <th class="px-5 py-3 text-start text-xs font-black text-slate-500 uppercase tracking-wider w-72">{{ __('tenders.quote_item_notes') }}</th>
                    <th class="px-5 py-3 w-10"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                <template x-for="(item, index) in items" :key="item._key">
                    <tr>
                        <td class="px-5 py-2.5">
                            <select :name="`items[${index}][material_id]`" x-model="item.material_id" @change="onMaterialChange(item)" class="js-select2 form-select" required>
                                <option value="">{{ __('app.select') }}</option>
                                @foreach($materials as $material)
                                    <option value="{{ $material->id }}">{{ $material->localized_name }} ({{ $material->code }})</option>
                                @endforeach
                                <template x-for="m in quickAddedMaterials" :key="m.id">
                                    <option :value="String(m.id)" x-text="m.label"></option>
                                </template>
                            </select>
                            <input type="hidden" :name="`items[${index}][ciat_model]`" :value="item.ciat_model || ''">
                            <p x-show="item.ciat_model" class="mt-1 text-sm font-bold" dir="ltr" x-text="item.ciat_model"></p>
                            <template x-if="item.material_id">
                                <div class="mt-1.5 text-[11px] text-slate-500 space-y-1">
                                    <p>
                                        <i class="fa-solid fa-warehouse text-slate-400"></i>
                                        {{ __('tenders.quote_material_current_stock') }}:
                                        <span class="font-bold text-slate-700" x-text="fmt(materialStock[item.material_id] || 0)"></span>
                                    </p>
                                    <template x-if="(materialHistory[item.material_id] || []).length">
                                        <details>
                                            <summary class="text-indigo-600 hover:underline cursor-pointer">
                                                {{ __('tenders.quote_material_price_history') }}
                                                (<span x-text="(materialHistory[item.material_id] || []).length"></span>)
                                            </summary>
                                            <ul class="mt-1 space-y-0.5 ps-3">
                                                <template x-for="h in (materialHistory[item.material_id] || [])" :key="h.number">
                                                    <li dir="ltr" x-text="h.date + ' — ' + h.number + ' — ' + fmt(h.unit_price)"></li>
                                                </template>
                                            </ul>
                                        </details>
                                    </template>
                                    <p x-show="!(materialHistory[item.material_id] || []).length" class="text-slate-400">{{ __('tenders.quote_material_no_history') }}</p>
                                </div>
                            </template>
                        </td>
                        <td class="px-5 py-2.5">
                            <input type="number" :name="`items[${index}][quantity]`" x-model="item.quantity"
                                   step="0.001" min="0.001" dir="ltr" class="form-input" required>
                        </td>
                        <td class="px-5 py-2.5">
                            <select :name="`items[${index}][unit_id]`" x-model="item.unit_id" class="js-select2 form-select" required>
                                <option value="">{{ __('app.select') }}</option>
                                @foreach($units as $unit)
                                    <option value="{{ $unit->id }}">{{ $unit->localized_name }}</option>
                                @endforeach
                            </select>
                        </td>
                        <td class="px-5 py-2.5">
                            <input type="number" :name="`items[${index}][unit_price]`" x-model="item.unit_price"
                                   step="0.001" min="0" dir="ltr" class="form-input" required>
                            {{-- Hidden field carries the locked-in rate at save time --}}
                            <input type="hidden" :name="`items[${index}][item_currency_rate]`" :value="item.item_currency_rate">
                            {{-- Currency picker per item — empty value means "same as quote currency" --}}
                            <select :name="`items[${index}][item_currency_id]`" x-model="item.item_currency_id"
                                    @change="onItemCurrencyChange(item)"
                                    class="form-select mt-1 !py-0.5 !text-xs w-full">
                                <option value="" x-text="'(' + (currencies[quoteCurrencyId]?.code || '...') + ')'"></option>
                                @foreach($currencies as $c)
                                    <option value="{{ $c->id }}">{{ $c->code }} — {{ $c->localized_name }}</option>
                                @endforeach
                            </select>
                            {{-- Default-currency equivalent shown when item is priced in a foreign currency --}}
                            <template x-if="showDefaultEquivalent(item) && (parseFloat(item.quantity)||0) * (parseFloat(item.unit_price)||0) > 0">
                                <p class="text-[11px] text-slate-400 mt-1" dir="ltr">
                                    ≈ <span x-text="fmt(itemTotalInDefault(item))"></span>
                                    <span>{{ $defaultCurrency?->code ?? 'JOD' }}</span>
                                </p>
                            </template>
                        </td>
                        <td class="px-5 py-2.5">
                            <div class="space-y-1">
                                <template x-for="(note, nIndex) in item.notes" :key="nIndex">
                                    <div class="flex items-center gap-1">
                                        <input type="text" :name="`items[${index}][notes][${nIndex}]`" x-model="item.notes[nIndex]"
                                               class="form-input !py-1 !text-xs" placeholder="{{ __('tenders.quote_item_note_placeholder') }}">
                                        <button type="button" @click="item.notes.splice(nIndex, 1)"
                                                class="p-1 text-slate-300 hover:text-rose-600 flex-shrink-0">
                                            <i class="fa-solid fa-xmark text-xs"></i>
                                        </button>
                                    </div>
                                </template>
                                <button type="button" @click="item.notes.push('')"
                                        class="text-xs font-semibold text-indigo-600 hover:underline">
                                    <i class="fa-solid fa-plus"></i> {{ __('tenders.quote_add_item_note') }}
                                </button>
                            </div>
                        </td>
                        <td class="px-5 py-2.5 text-center">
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
</div>

<div class="card mb-5">
    <div class="card-header">
        <h3 class="font-bold text-slate-700 flex items-center gap-2">
            <i class="fa-solid fa-calculator text-orange-500 text-sm"></i>
            {{ __('tenders.quote_summary') }}
        </h3>
    </div>
    <div class="px-6 py-5 grid grid-cols-1 sm:grid-cols-2 gap-x-8 gap-y-5">
        <div>
            <label class="form-label">{{ __('tenders.quote_discount') }}</label>
            <div class="grid grid-cols-3 gap-2">
                <select name="discount_type" x-model="discountType" class="form-select @error('discount_type') is-invalid @enderror">
                    <option value="amount">{{ __('tenders.quote_discount_amount') }}</option>
                    <option value="percent">{{ __('tenders.quote_discount_percent') }}</option>
                </select>
                <input type="number" name="discount_value" x-model="discountValue" step="0.001" min="0" dir="ltr"
                       :max="discountType === 'percent' ? {{ $discountLimit->max_discount_percent ?? 100 }} : {{ $discountLimit->max_discount_amount ?? 'null' }}"
                       class="form-input col-span-2 @error('discount_value') is-invalid @enderror">
            </div>
            @if($discountLimit->max_discount_percent !== null || $discountLimit->max_discount_amount !== null)
                <p class="text-xs text-slate-400 mt-1.5">
                    {{ __('tenders.quote_discount_limit_hint', [
                        'percent' => $discountLimit->max_discount_percent !== null ? $discountLimit->max_discount_percent . '%' : '—',
                        'amount'  => $discountLimit->max_discount_amount !== null ? $discountLimit->max_discount_amount : '—',
                    ]) }}
                </p>
            @endif
            @error('discount_type')<p class="form-error"><i class="fa-solid fa-circle-exclamation"></i>{{ $message }}</p>@enderror
            @error('discount_value')<p class="form-error"><i class="fa-solid fa-circle-exclamation"></i>{{ $message }}</p>@enderror
        </div>

        <div>
            <div class="hidden sm:block h-[26px]" aria-hidden="true"></div>
            <dl class="space-y-2 text-sm bg-slate-50 border border-slate-100 rounded-xl px-5 py-4">
                <div class="flex justify-between">
                    <dt class="text-slate-500 font-medium">{{ __('tenders.quote_subtotal') }}</dt>
                    <dd class="font-bold text-slate-800" dir="ltr" x-text="fmt(subtotal) + ' ' + (currencies[quoteCurrencyId]?.code || '')"></dd>
                </div>
                <div class="flex justify-between">
                    <dt class="text-slate-500 font-medium">{{ __('tenders.quote_discount') }}</dt>
                    <dd class="font-bold text-rose-600" dir="ltr" x-text="'- ' + fmt(discountAmount) + ' ' + (currencies[quoteCurrencyId]?.code || '')"></dd>
                </div>
                <div class="flex justify-between pt-2 border-t border-slate-200">
                    <dt class="text-slate-700 font-bold">{{ __('tenders.quote_total') }}</dt>
                    <dd class="font-black text-lg text-orange-700" dir="ltr" x-text="fmt(total) + ' ' + (currencies[quoteCurrencyId]?.code || '')"></dd>
                </div>
            </dl>
        </div>
    </div>
</div>

{{-- Installments card --}}
<div class="card mb-5" x-data="{
    installments: {{ Js::from(old('installments', $seedInstallments ?? [['description'=>'','percentage'=>'']])) }},
    addInstallment() { this.installments.push({ description: '', percentage: '' }); },
    removeInstallment(i) { this.installments.splice(i, 1); },
    get installmentsTotal() {
        return this.installments.reduce((sum, r) => sum + (parseFloat(r.percentage) || 0), 0);
    },
    get installmentsTotalOk() {
        return this.installments.length === 0 || Math.round(this.installmentsTotal * 100) === 10000;
    },
}">
    <div class="card-header">
        <h3 class="font-bold text-slate-700 flex items-center gap-2">
            <i class="fa-solid fa-calendar-check text-orange-500 text-sm"></i>
            {{ __('tenders.quote_installments') }}
        </h3>
        <button type="button" @click="addInstallment()" class="btn-secondary btn-sm">
            <i class="fa-solid fa-plus"></i>
            {{ __('tenders.add_installment') }}
        </button>
    </div>
    <div class="px-5">
        @error('installments')<p class="form-error"><i class="fa-solid fa-circle-exclamation"></i>{{ $message }}</p>@enderror
    </div>
    <div class="overflow-x-auto">
        <template x-if="installments.length === 0">
            <p class="text-sm text-slate-400 px-5 py-4">{{ __('tenders.no_installments') }}</p>
        </template>
        <table class="w-full" x-show="installments.length > 0">
            <thead class="bg-slate-50 border-b border-slate-100">
                <tr>
                    <th class="px-5 py-3 text-start text-xs font-black text-slate-500 uppercase tracking-wider">{{ __('tenders.installment_description') }}</th>
                    <th class="px-5 py-3 text-start text-xs font-black text-slate-500 uppercase tracking-wider w-36">{{ __('tenders.installment_percentage') }} <span class="text-rose-500">*</span></th>
                    <th class="px-5 py-3 w-10"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                <template x-for="(row, index) in installments" :key="index">
                    <tr>
                        <td class="px-5 py-2.5">
                            <input type="text" :name="`installments[${index}][description]`" x-model="row.description"
                                   class="form-input" placeholder="{{ __('tenders.installment_description') }}">
                        </td>
                        <td class="px-5 py-2.5">
                            <input type="number" :name="`installments[${index}][percentage]`" x-model="row.percentage"
                                   step="0.01" min="0" max="100" dir="ltr" class="form-input">
                        </td>
                        <td class="px-5 py-2.5 text-center">
                            <button type="button" @click="removeInstallment(index)"
                                    class="p-1.5 text-slate-400 hover:text-rose-600 hover:bg-rose-50 rounded-lg transition-all">
                                <i class="fa-solid fa-trash text-sm"></i>
                            </button>
                        </td>
                    </tr>
                </template>
            </tbody>
        </table>
        <div x-show="installments.length > 0" class="px-5 py-3 border-t border-slate-100 flex items-center justify-end gap-2">
            <span class="text-sm text-slate-500">{{ __('tenders.installments_total') }}:</span>
            <span class="text-sm font-black" dir="ltr"
                  :class="installmentsTotalOk ? 'text-emerald-600' : 'text-rose-600'"
                  x-text="installmentsTotal.toFixed(2) + '%'"></span>
            <span x-show="!installmentsTotalOk" class="text-xs text-rose-500">
                <i class="fa-solid fa-triangle-exclamation"></i> {{ __('tenders.installments_must_total_100') }}
            </span>
            <span x-show="installmentsTotalOk" class="text-xs text-emerald-500">
                <i class="fa-solid fa-circle-check"></i>
            </span>
        </div>
    </div>
</div>

{{-- Choose-from-analysis modal --}}
<div x-show="showAnalysisPicker" x-cloak
     class="fixed inset-0 z-[9998] flex items-center justify-center bg-slate-900/40 backdrop-blur-sm p-4">
    <div @click.outside="showAnalysisPicker = false" class="bg-white rounded-2xl shadow-2xl w-full max-w-2xl max-h-[85vh] flex flex-col">
        <div class="px-6 py-5 border-b border-slate-100 flex items-center justify-between">
            <h3 class="font-bold text-slate-800">{{ __('tenders.quote_choose_from_analysis') }}</h3>
            <button type="button" @click="showAnalysisPicker = false" class="p-1.5 text-slate-400 hover:text-rose-600 hover:bg-rose-50 rounded-lg transition-all">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>
        <div class="px-6 py-4 border-b border-slate-100">
            <label class="form-label">{{ __('tenders.price_analyses_list') }}</label>
            <select x-model="selectedAnalysisId" class="form-select">
                <option value="">{{ __('app.select') }}</option>
                <template x-for="a in priceAnalyses" :key="a.id">
                    <option :value="a.id" x-text="a.number"></option>
                </template>
            </select>
        </div>
        <div class="px-6 py-4 overflow-y-auto flex-1">
            <template x-if="selectedAnalysisId && selectedAnalysisItems.length === 0">
                <p class="text-sm text-slate-400 text-center py-6">{{ __('tenders.quote_analysis_no_items') }}</p>
            </template>
            <template x-if="!selectedAnalysisId">
                <p class="text-sm text-slate-400 text-center py-6">{{ __('tenders.quote_select_analysis_first') }}</p>
            </template>
            <div class="space-y-2">
                <template x-for="(analysisItem, aIndex) in selectedAnalysisItems" :key="aIndex">
                    <div class="flex items-center justify-between gap-3 border border-slate-200 rounded-xl px-4 py-2.5">
                        <div>
                            <p class="font-bold text-slate-800 text-sm" x-text="analysisItem.material_name"></p>
                            <p class="text-xs text-slate-400" dir="ltr" x-text="(analysisItem.ciat_model || '') + ' — Qty: ' + analysisItem.quantity + ' — ' + fmt(analysisItem.unit_price)"></p>
                        </div>
                        <button type="button" @click="addFromAnalysis(analysisItem)" class="btn-secondary btn-sm flex-shrink-0">
                            <i class="fa-solid fa-plus"></i>
                            {{ __('app.add') }}
                        </button>
                    </div>
                </template>
            </div>
        </div>
        <div class="px-6 py-4 border-t border-slate-100 flex items-center justify-end">
            <button type="button" @click="showAnalysisPicker = false" class="btn-secondary">{{ __('app.close') }}</button>
        </div>
    </div>
</div>

</div>{{-- end x-data="priceQuoteForm()" --}}

@push('scripts')
<script>
    document.addEventListener('alpine:init', () => {
        Alpine.data('priceQuoteForm', () => {
            const d = window.__pqData;
            return {
                // _key is a stable per-row identity for Alpine x-for :key — NOT array index.
                // Keying by index broke the select2 widget once rows reordered after a delete.
                // _keySeq must start past the highest _key already in seeded rows so the first
                // addItem() call never reuses an existing key (a duplicate key breaks Alpine DOM diffing).
                _keySeq: d.keySeq,
                nextKey() { return ++this._keySeq; },
                items: d.items,
                logoOptions: d.logoOptions,
                logoSlots: d.logoSlots,
                branchId: d.branchId,
                selectAllLogos() { this.logoSlots = Object.keys(this.logoOptions[this.branchId] || {}); },
                changeBranch(id) {
                    if (String(id) !== String(this.branchId)) {
                        this.branchId = id;
                        this.selectAllLogos();
                    }
                },
                quickAddedMaterials: [],
                materialUnitIds: d.materialUnitIds,
                currencies: d.currencies,
                defaultCurrencyId: d.defaultCurrencyId,
                quoteCurrencyId: d.quoteCurrencyId,

                // Handles material-quick-added window event dispatched from the quick-add modal.
                // The modal lives in a separate Alpine scope so it communicates via window events.
                handleMaterialQuickAdded(event) {
                    const detail = event.detail;
                    this.quickAddedMaterials.push(detail);
                    this.materialUnitIds[String(detail.id)] = detail.unitId;
                    if (this.items.length === 1 && !this.items[0].material_id) {
                        this.items[0].material_id = String(detail.id);
                        this.items[0].unit_id = detail.unitId || '';
                        this.items[0].item_currency_id = this.defaultCurrencyId;
                        this.items[0].item_currency_rate = this.currencies[this.defaultCurrencyId]?.rate ?? null;
                    } else {
                        this.addItem();
                        this.items[this.items.length - 1].material_id = String(detail.id);
                        this.items[this.items.length - 1].unit_id = detail.unitId || '';
                    }
                    this.$nextTick(() => window.initSelect2());
                },

                addItem() {
                    const defId = this.defaultCurrencyId;
                    this.items.push({
                        material_id: '', unit_id: '',
                        item_currency_id: defId,
                        item_currency_rate: this.currencies[defId]?.rate ?? null,
                        quantity: '', unit_price: '', notes: [''],
                        _key: this.nextKey(),
                    });
                    this.$nextTick(() => window.initSelect2());
                },

                // Default a row's unit to the material's own unit — still editable afterward.
                onMaterialChange(item) {
                    item.ciat_model = '';
                    item.unit_id = this.materialUnitIds[item.material_id] || '';
                },

                removeItem(i) {
                    if (this.items.length > 1) this.items.splice(i, 1);
                },

                // Convert one item line to the quote's currency for the running total.
                // item_currency_id = '' means "same as quote currency" (backward-compat for old items
                // loaded from DB that have no stored currency). New items are defaulted to the system
                // default currency (JOD) so they are properly converted when the quote currency differs.
                itemTotalInQuoteCurrency(item) {
                    const qty = parseFloat(item.quantity) || 0;
                    const price = parseFloat(item.unit_price) || 0;
                    const amt = qty * price;
                    if (!item.item_currency_id) return amt;
                    if (item.item_currency_id === this.quoteCurrencyId) return amt;
                    const itemCurr = this.currencies[item.item_currency_id];
                    const quoteCurr = this.currencies[this.quoteCurrencyId];
                    if (!itemCurr || !quoteCurr || quoteCurr.rate === 0) return amt;
                    return amt * itemCurr.rate / quoteCurr.rate;
                },

                // Default-currency (JOD) equivalent for the hint shown next to foreign-currency items.
                itemTotalInDefault(item) {
                    const qty = parseFloat(item.quantity) || 0;
                    const price = parseFloat(item.unit_price) || 0;
                    const amt = qty * price;
                    const itemCurrId = item.item_currency_id || this.quoteCurrencyId;
                    const itemCurr = this.currencies[itemCurrId];
                    return itemCurr ? amt * itemCurr.rate : amt;
                },

                // Show JOD hint only when the item is priced in a non-default currency.
                showDefaultEquivalent(item) {
                    if (!item.item_currency_id) {
                        return this.quoteCurrencyId && this.quoteCurrencyId !== this.defaultCurrencyId;
                    }
                    return item.item_currency_id !== this.defaultCurrencyId;
                },

                onItemCurrencyChange(item) {
                    item.item_currency_rate = item.item_currency_id
                        ? (this.currencies[item.item_currency_id]?.rate ?? null)
                        : null;
                },

                discountType: d.discountType,
                discountValue: d.discountValue,

                get subtotal() {
                    return this.items.reduce((sum, i) => sum + this.itemTotalInQuoteCurrency(i), 0);
                },
                get discountAmount() {
                    const value = parseFloat(this.discountValue) || 0;
                    const amount = this.discountType === 'percent'
                        ? this.subtotal * value / 100
                        : value;
                    return Math.min(Math.max(amount, 0), this.subtotal);
                },
                get total() { return this.subtotal - this.discountAmount; },

                fmt(n) {
                    return Number(n).toLocaleString('en-US', { minimumFractionDigits: 3, maximumFractionDigits: 3 });
                },

                type: d.type,
                customerId: d.customerId,
                customerHistory: d.customerHistory,
                get customerHistoryList() { return this.customerHistory[this.customerId] || []; },
                materialHistory: d.materialHistory,
                materialStock: d.materialStock,
                priceAnalyses: d.priceAnalyses,
                selectedAnalysisId: '',
                showAnalysisPicker: false,

                get selectedAnalysisItems() {
                    const a = this.priceAnalyses.find(x => String(x.id) === String(this.selectedAnalysisId));
                    return a ? a.items : [];
                },

                addFromAnalysis(analysisItem) {
                    const newItem = {
                        material_id: analysisItem.material_id,
                        quantity: analysisItem.quantity,
                        unit_price: analysisItem.unit_price,
                        unit_id: this.materialUnitIds[analysisItem.material_id] || '',
                        ciat_model: analysisItem.ciat_model,
                        notes: analysisItem.notes?.length ? [...analysisItem.notes] : [''],
                        item_currency_id: this.defaultCurrencyId,
                        item_currency_rate: this.currencies[this.defaultCurrencyId]?.rate ?? null,
                        _key: this.nextKey(),
                    };
                    // A brand-new quote starts with one empty placeholder row — fill it instead of
                    // appending after it, so "Choose From Analysis" never leaves a stray empty row.
                    if (this.items.length === 1 && !this.items[0].material_id) {
                        this.items[0] = newItem;
                    } else {
                        this.items.push(newItem);
                    }
                    this.$nextTick(() => window.initSelect2());
                },
            };
        });
    });

    // Client-side installments-total check — mirrors the server-side validation in PriceQuoteController.
    document.addEventListener('submit', function (e) {
        const percentageInputs = e.target.querySelectorAll ? e.target.querySelectorAll('input[name$="][percentage]"]') : null;
        if (!percentageInputs || percentageInputs.length === 0) return;
        const filled = Array.from(percentageInputs).filter((el) => el.value !== '');
        if (filled.length === 0) return;
        const total = filled.reduce((sum, el) => sum + (parseFloat(el.value) || 0), 0);
        if (Math.round(total * 100) !== 10000) {
            e.preventDefault();
            alert('{{ __('tenders.installments_must_total_100') }}');
            percentageInputs[0].closest('.card')?.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }
    }, true);
</script>
@endpush
