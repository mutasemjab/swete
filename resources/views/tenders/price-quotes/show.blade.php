@extends('layouts.app')

@section('title', $priceQuote->number)
@section('breadcrumb', $priceQuote->number)

@section('content')

@unless($priceQuote->is_current)
    <div class="card !bg-amber-50 !border-amber-200 px-5 py-4 mb-5 flex items-center justify-between gap-3">
        <p class="font-bold text-amber-800">
            <i class="fa-solid fa-triangle-exclamation"></i>
            {{ __('tenders.quote_old_version_banner') }}
        </p>
        @if($priceQuote->root)
            <a href="{{ route('price-quotes.show', $priceQuote->root) }}" class="btn-secondary btn-sm">
                {{ __('tenders.quote_view_current_version') }}
            </a>
        @endif
    </div>
@endunless

@php($printQuote = ($priceQuote->is_current ? ($liveQuote->customerVersion ?? $priceQuote) : $priceQuote))
@if(blank($printQuote->creator?->phone))
    <p role="status" class="card !bg-amber-50 text-amber-800 px-5 py-3 mb-4">
        <i class="fa-solid fa-triangle-exclamation"></i> {{ __('quotations.phone_missing') }}
    </p>
@endif

<div class="page-header">
    <div>
        <h1 class="page-title">{{ $priceQuote->number }}</h1>
        <p class="page-subtitle">{{ __('tenders.price_quote') }}</p>
    </div>
    <div class="flex flex-wrap items-center gap-2">
        @if($priceQuote->invoice_id)
            <a href="{{ route('accounting.invoices.show', $priceQuote->invoice_id) }}" class="btn-primary">
                <i class="fa-solid fa-file-invoice-dollar"></i>
                {{ __('tenders.quote_view_invoice') }}
            </a>
        @elseif($priceQuote->is_current && ($priceQuote->assigned_to === Auth::id() || Auth::user()->can('accounting.invoices.create')))
            <form action="{{ route('price-quotes.convert-to-invoice', $priceQuote) }}" method="POST">
                @csrf
                <button type="submit" class="btn-primary">
                    <i class="fa-solid fa-file-invoice-dollar"></i>
                    {{ __('tenders.quote_convert_to_invoice') }}
                </button>
            </form>
        @endif
        @foreach(['ar', 'en'] as $lang)
            <a href="{{ route('price-quotes.word', ['priceQuote' => $printQuote, 'lang' => $lang]) }}" class="btn-secondary">
                <i class="fa-solid fa-file-word text-blue-600"></i> {{ __('quotations.word') }} {{ strtoupper($lang) }}
            </a>
        @endforeach
        <a href="{{ route('price-quotes.print', ['priceQuote' => $printQuote, 'lang' => 'ar']) }}" target="_blank" class="btn-secondary">
            <i class="fa-solid fa-print"></i>
            {{ __('tenders.quote_print_ar') }}
        </a>
        <a href="{{ route('price-quotes.print', ['priceQuote' => $printQuote, 'lang' => 'en']) }}" target="_blank" class="btn-secondary">
            <i class="fa-solid fa-print"></i>
            {{ __('tenders.quote_print_en') }}
        </a>
        @if($priceQuote->is_current && ! $priceQuote->isLocked())
            <a href="{{ route('price-quotes.edit', $priceQuote) }}" class="btn-secondary">
                <i class="fa-solid fa-pen"></i>
                {{ __('app.edit') }}
            </a>
            <form action="{{ route('price-quotes.add-option', $priceQuote) }}" method="POST">
                @csrf
                <button type="submit" class="btn-secondary">
                    <i class="fa-solid fa-clone"></i>
                    {{ __('tenders.quote_add_option') }}
                </button>
            </form>
        @endif
        @include('components.back-link', ['url' => $backUrl])
    </div>
</div>

@include('tenders.price-quotes._customer-selection')

@php($siblingOptions = $priceQuote->siblingOptions->where('id', '!=', $priceQuote->id))
@if($priceQuote->is_current && $siblingOptions->isNotEmpty())
<div class="card overflow-hidden mb-5">
    <div class="card-header">
        <h3 class="font-bold text-slate-700">{{ __('tenders.quote_sibling_options') }}</h3>
    </div>
    <div class="px-6 py-4">
        @foreach($siblingOptions as $option)
            <div class="flex flex-wrap gap-3 items-center justify-between p-3 border-b border-slate-100 last:border-0 {{ $option->accepted_version_id ? 'bg-emerald-50 rounded-lg' : '' }}">
                <span class="text-sm text-slate-600">
                    <span class="font-mono font-bold" dir="ltr">{{ $option->number }}</span>
                    — <span class="font-bold" dir="ltr">{{ number_format((float) ($option->acceptedVersion ?? $option)->total, 3) }} {{ ($option->acceptedVersion ?? $option)->currency?->code }}</span>
                    @if($option->acceptedVersion)<span class="badge bg-emerald-100 text-emerald-800">✓ {{ __('quotations.accepted_option') }} · {{ $option->acceptedVersion->number }}</span>@endif
                </span>
                <a href="{{ route('price-quotes.show', $option) }}" class="btn-secondary btn-sm">
                    <i class="fa-solid fa-eye"></i> {{ __('app.view') }}
                </a>
            </div>
        @endforeach
    </div>
</div>
@endif

@if($priceQuote->is_current && $priceQuote->versions->isNotEmpty())
<div class="card overflow-hidden mb-5">
    <div class="card-header">
        <h3 class="font-bold text-slate-700">{{ __('tenders.quote_version_history') }}</h3>
    </div>
    <div class="px-6 py-4">
        @foreach($priceQuote->versions as $oldVersion)
            <div class="flex items-center justify-between py-2 border-b border-slate-100 last:border-0">
                <span class="text-sm text-slate-600">
                    <span class="font-mono font-bold" dir="ltr">{{ $oldVersion->number }}</span>
                    — <span dir="ltr">{{ $oldVersion->updated_at->format('Y-m-d H:i') }}</span>
                </span>
                <a href="{{ route('price-quotes.show', $oldVersion) }}" class="btn-secondary btn-sm">
                    <i class="fa-solid fa-eye"></i> {{ __('app.view') }}
                </a>
            </div>
        @endforeach
    </div>
</div>
@endif

<div class="card px-6 py-5 mb-5">
    <dl class="grid grid-cols-1 sm:grid-cols-3 gap-4 text-sm">
        <div>
            <dt class="text-slate-400 font-medium mb-0.5">{{ __('accounting.customer') }}</dt>
            <dd class="font-bold text-slate-800">{{ $priceQuote->customer?->localized_name }} ({{ $priceQuote->customer?->code }})</dd>
        </div>
        <div>
            <dt class="text-slate-400 font-medium mb-0.5">{{ __('tenders.quote_tender') }}</dt>
            <dd class="font-bold text-slate-800">
                @if($priceQuote->tender)
                    <a href="{{ route('tenders.show', $priceQuote->tender) }}" class="text-indigo-600 hover:underline">{{ $priceQuote->tender->number }}</a>
                @else
                    —
                @endif
            </dd>
        </div>
        <div>
            <dt class="text-slate-400 font-medium mb-0.5">{{ __('tenders.quote_date') }}</dt>
            <dd class="font-bold text-slate-800">{{ $priceQuote->date->format('Y-m-d') }}</dd>
        </div>
        <div>
            <dt class="text-slate-400 font-medium mb-0.5">{{ __('external_purchases.request_branch') }}</dt>
            <dd class="font-bold text-slate-800">{{ $priceQuote->branch?->localized_name }}</dd>
        </div>
        <div>
            <dt class="text-slate-400 font-medium mb-0.5">{{ __('tenders.tender_currency') }}</dt>
            <dd class="font-bold text-slate-800">{{ $priceQuote->currency?->localized_name }} ({{ $priceQuote->currency?->code }})</dd>
        </div>
        <div>
            <dt class="text-slate-400 font-medium mb-0.5">{{ __('tenders.quote_validity_weeks') }}</dt>
            <dd class="font-bold text-slate-800">{{ $priceQuote->validity_weeks ?? '—' }}</dd>
        </div>
        <div>
            <dt class="text-slate-400 font-medium mb-0.5">{{ __('tenders.quote_supply_scope') }}</dt>
            <dd class="font-bold text-slate-800">{{ $priceQuote->supplyScope?->localized_name ?? '—' }}</dd>
        </div>
        <div>
            <dt class="text-slate-400 font-medium mb-0.5">{{ __('tenders.quote_delivery_term') }}</dt>
            <dd class="font-bold text-slate-800">{{ $priceQuote->deliveryTerm?->localized_name ?? '—' }}</dd>
        </div>
        <div class="sm:col-span-3 flex flex-wrap gap-2">
            <span class="badge {{ $priceQuote->winching_included ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-100 text-slate-500' }}">{{ __('tenders.quote_winching_included') }}: {{ $priceQuote->winching_included ? __('app.yes') : __('app.no') }}</span>
            <span class="badge {{ $priceQuote->sales_tax_included ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-100 text-slate-500' }}">{{ __('tenders.quote_sales_tax_included') }}: {{ $priceQuote->sales_tax_included ? __('app.yes') : __('app.no') }}</span>
            <span class="badge {{ $priceQuote->customs_fees_included ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-100 text-slate-500' }}">{{ __('tenders.quote_customs_fees_included') }}: {{ $priceQuote->customs_fees_included ? __('app.yes') : __('app.no') }}</span>
        </div>
        @if($priceQuote->notes)
        <div class="sm:col-span-3">
            <dt class="text-slate-400 font-medium mb-0.5">{{ __('accounting.invoice_notes') }}</dt>
            <dd class="text-slate-700">{{ $priceQuote->notes }}</dd>
        </div>
        @endif
        @if($priceQuote->additional_terms)
        <div class="sm:col-span-3">
            <dt class="text-slate-400 font-medium mb-0.5">{{ __('tenders.quote_additional_terms') }}</dt>
            <dd class="text-slate-700 whitespace-pre-line">{{ $priceQuote->additional_terms }}</dd>
        </div>
        @endif
        <div>
            <dt class="text-slate-400 font-medium mb-0.5">{{ __('tenders.quote_assigned_to') }}</dt>
            <dd class="font-bold text-slate-800">
                @if($priceQuote->invoice_id)
                    <span class="badge bg-emerald-100 text-emerald-700">{{ __('tenders.quote_status_invoiced') }}</span>
                @elseif($priceQuote->assignee)
                    {{ $priceQuote->assignee->name }}
                    <span class="badge bg-violet-100 text-violet-700 ms-1">{{ __('tenders.quote_status_pending_invoice') }}</span>
                @else
                    <span class="text-slate-400 font-normal">{{ __('tenders.quote_unassigned') }}</span>
                @endif
            </dd>
        </div>
    </dl>
</div>

<div class="card overflow-hidden mb-5" x-data="{ requesting: false, selected: [] }">
    <div class="card-header flex items-center justify-between flex-wrap gap-2">
        <h3 class="font-bold text-slate-700">{{ __('tenders.quote_items') }}</h3>
        <div class="flex items-center gap-2">
            <p class="text-xs text-slate-400" x-show="requesting">{{ __('material_orders.request_from_quote_select_hint') }}</p>
            <button type="button" class="btn-secondary btn-sm" x-show="!requesting" @click="requesting = true">
                <i class="fa-solid fa-cart-shopping"></i>
                {{ __('material_orders.request_from_quote') }}
            </button>
            <button type="button" class="btn-secondary btn-sm" x-show="requesting" @click="requesting = false; selected = []">{{ __('app.cancel') }}</button>
            <button type="submit" form="request-materials-form" class="btn-primary btn-sm" x-show="requesting" :disabled="selected.length === 0">{{ __('app.done') }}</button>
        </div>
    </div>
    <form id="request-materials-form" action="{{ route('price-quotes.request-materials', $priceQuote) }}" method="POST">
        @csrf
        <div x-show="requesting" x-cloak class="px-5 py-3 max-w-sm">@include('material-orders.tickets._channel')</div>
        @error('channel')<p class="form-error px-5">{{ $message }}</p>@enderror
        <div class="overflow-x-auto">
            <table class="w-full">
                <thead class="bg-slate-50 border-b border-slate-100">
                    <tr>
                        <th class="px-5 py-3 w-10" x-show="requesting"></th>
                        <th class="px-5 py-3 text-start text-xs font-black text-slate-500 uppercase tracking-wider">{{ __('warehouse.material') }}</th>
                        <th class="px-5 py-3 text-start text-xs font-black text-slate-500 uppercase tracking-wider">{{ __('warehouse.voucher_item_quantity') }}</th>
                        <th class="px-5 py-3 text-start text-xs font-black text-slate-500 uppercase tracking-wider">{{ __('tenders.quote_item_unit') }}</th>
                        <th class="px-5 py-3 text-start text-xs font-black text-slate-500 uppercase tracking-wider">{{ __('accounting.invoice_item_unit_price') }}</th>
                        <th class="px-5 py-3 text-start text-xs font-black text-slate-500 uppercase tracking-wider">{{ __('accounting.invoice_item_total') }}</th>
                        <th class="px-5 py-3 text-start text-xs font-black text-slate-500 uppercase tracking-wider">{{ __('tenders.quote_item_notes') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach($priceQuote->items as $item)
                    <tr>
                        <td class="px-5 py-3" x-show="requesting">
                            <input type="checkbox" name="item_ids[]" value="{{ $item->id }}" x-model="selected">
                        </td>
                        <td class="px-5 py-3">
                            <span class="font-bold text-slate-800">@foreach($item->descriptionLines() as $line)@unless($loop->first)<br>@endunless<bdi>{{ $line }}</bdi>@endforeach</span>
                        </td>
                        <td class="px-5 py-3 text-slate-700">{{ number_format($item->quantity, 3) }}</td>
                        <td class="px-5 py-3 text-slate-700">{{ $item->unit?->localized_name ?? '—' }}</td>
                        <td class="px-5 py-3 text-slate-700"><bdi>{{ number_format($priceQuote->convertedUnitPrice($item), 3) }} {{ $priceQuote->currency?->code }}</bdi></td>
                        <td class="px-5 py-3 font-bold text-slate-800"><bdi>{{ number_format(round($priceQuote->convertedUnitPrice($item) * $item->quantity, 3), 3) }} {{ $priceQuote->currency?->code }}</bdi></td>
                        <td class="px-5 py-3 text-xs text-slate-600">
                            @forelse($item->notes ?? [] as $note)
                                <p>• {{ $note }}</p>
                            @empty
                                —
                            @endforelse
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </form>
</div>

<div class="flex justify-end">
    <div class="card px-6 py-5 w-full sm:w-80">
        <dl class="space-y-2 text-sm">
            <div class="flex justify-between">
                <dt class="text-slate-500 font-medium">{{ __('tenders.quote_subtotal') }}</dt>
                <dd class="font-bold text-slate-800">{{ number_format($priceQuote->subtotal, 3) }}</dd>
            </div>
            <div class="flex justify-between">
                <dt class="text-slate-500 font-medium">
                    {{ __('tenders.quote_discount') }}
                    @if($priceQuote->discount_type === 'percent' && $priceQuote->discount_amount > 0)
                        <span class="text-xs text-slate-400" dir="ltr">({{ rtrim(rtrim(number_format($priceQuote->discount_value, 3), '0'), '.') }}%)</span>
                    @endif
                </dt>
                <dd class="font-bold text-rose-600">- {{ number_format($priceQuote->discount_amount, 3) }}</dd>
            </div>
            <div class="flex justify-between pt-2 border-t border-slate-200">
                <dt class="text-slate-700 font-bold">{{ __('tenders.quote_total') }}</dt>
                <dd class="font-black text-lg text-orange-700">{{ number_format($priceQuote->total, 3) }} {{ $priceQuote->currency?->code }}</dd>
            </div>
        </dl>
    </div>
</div>

@if($priceQuote->installments->isNotEmpty())
<div class="card mb-5">
    <div class="card-header">
        <h3 class="font-bold text-slate-700 flex items-center gap-2">
            <i class="fa-solid fa-calendar-check text-orange-500 text-sm"></i>
            {{ __('tenders.quote_installments') }}
        </h3>
    </div>
    <div class="overflow-x-auto">
        <table class="w-full">
            <thead class="bg-slate-50 border-b border-slate-100">
                <tr>
                    <th class="px-5 py-3 text-start text-xs font-black text-slate-500 uppercase tracking-wider">{{ __('tenders.installment_description') }}</th>
                    <th class="px-5 py-3 text-start text-xs font-black text-slate-500 uppercase tracking-wider w-36">{{ __('tenders.installment_percentage') }}</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @foreach($priceQuote->installments as $installment)
                <tr>
                    <td class="px-5 py-3 text-sm text-slate-700">{{ $installment->description ?: '—' }}</td>
                    <td class="px-5 py-3 text-sm font-bold text-slate-800" dir="ltr">{{ number_format($installment->percentage, 2) }}%</td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
@endif
@endsection
