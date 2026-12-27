@extends('layouts.app')

@section('title', $ticket->number)
@section('breadcrumb', $ticket->number)

@php($backUrl = \App\Support\BackNavigation::url([], 'material-order-tickets.index'))

@section('content')
<div class="page-header">
    <div>
        <h1 class="page-title flex items-center gap-3">
            {{ $ticket->number }}
            @php($statusColors = ['open' => 'amber', 'converted' => 'emerald', 'cancelled' => 'slate'])
            <span class="badge bg-{{ $statusColors[$ticket->status] }}-100 text-{{ $statusColors[$ticket->status] }}-700">{{ __('material_orders.ticket_status_' . $ticket->status) }}</span>
        </h1>
        <p class="page-subtitle">{{ __('material_orders.ticket_requested_by_on', ['user' => $ticket->requester?->name, 'date' => $ticket->created_at->format('Y-m-d')]) }}</p>
    </div>
    @include('components.back-link', ['url' => $backUrl])
</div>

@if($ticket->status === 'converted' && $ticket->purchaseOrder)
<div class="card px-6 py-4 mb-5 text-sm text-emerald-700 bg-emerald-50">
    <i class="fa-solid fa-circle-check"></i>
    {{ __('material_orders.ticket_converted_hint', ['number' => $ticket->purchaseOrder->number]) }}
    <a href="{{ route('purchase-orders.show', $ticket->purchaseOrder) }}" class="font-bold hover:underline">{{ __('app.view') }}</a>
</div>
@endif

@can('warehouse.view')
<div class="card px-6 py-4 mb-5">
    <form action="{{ route('material-order-tickets.fulfillment-status.update', $ticket) }}" method="POST" class="flex flex-wrap items-center gap-3">
        @csrf
        @method('PATCH')
        <label class="text-sm font-bold text-slate-600">{{ __('material_orders.ticket_fulfillment_status') }}</label>
        <select name="fulfillment_status" class="js-select2 form-select !w-auto" onchange="this.form.submit()">
            <option value="">—</option>
            @foreach(['available', 'not_available', 'done', 'external_purchase'] as $status)
                <option value="{{ $status }}" @selected($ticket->fulfillment_status === $status)>{{ __('material_orders.ticket_fulfillment_status_' . $status) }}</option>
            @endforeach
        </select>
    </form>
</div>
@elseif($ticket->fulfillment_status)
<p class="text-xs text-slate-400 mb-3">
    {{ __('material_orders.ticket_fulfillment_status') }}: <span class="font-bold text-slate-600">{{ __('material_orders.ticket_fulfillment_status_' . $ticket->fulfillment_status) }}</span>
</p>
@endcan

<div class="card px-6 py-5 mb-5">
    @if($ticket->project)
        <p class="text-xs text-slate-400 mb-3">
            <i class="fa-solid fa-diagram-project"></i>
            {{ __('material_orders.ticket_project') }}: <span class="font-bold text-slate-600">{{ $ticket->project->number }} — {{ $ticket->project->localized_title }}</span>
        </p>
    @endif

    @if($ticket->priceQuote)
        <p class="text-xs text-slate-400 mb-3">
            <i class="fa-solid fa-file-invoice-dollar"></i>
            {{ __('material_orders.ticket_price_quote') }}: <span class="font-bold text-slate-600">{{ $ticket->priceQuote->number }} — {{ $ticket->priceQuote->customer?->name }}</span>
        </p>
    @endif

    @if($ticket->description)
        <p class="text-slate-700 mb-4">{{ $ticket->description }}</p>
    @endif

    @if($ticket->photo_url)
        <div class="mb-4">
            <p class="text-xs font-bold text-slate-500 mb-2">{{ __('material_orders.ticket_photo_title') }}</p>
            <a href="{{ $ticket->photo_url }}" target="_blank">
                <img src="{{ $ticket->photo_url }}" class="w-40 h-40 object-cover rounded-lg border border-slate-200">
            </a>
        </div>
    @endif

    @if($ticket->requested_by === auth()->id() || auth()->user()->can('warehouse.view'))
        <div x-data="{ editing: false, selected: {{ $ticket->visibleUsers->pluck('id')->toJson() }} }">
            @if(! $ticket->visibleUsers->isEmpty())
                <p class="text-xs text-slate-400 mb-1" x-show="!editing">
                    <i class="fa-solid fa-users"></i>
                    {{ __('material_orders.ticket_shared_with') }}: {{ $ticket->visibleUsers->pluck('name')->join(', ') }}
                </p>
            @endif
            <button type="button" class="text-xs font-bold text-indigo-600 hover:underline" x-show="!editing" @click="editing = true">
                {{ __('material_orders.ticket_edit_sharing') }}
            </button>

            <form x-show="editing" x-cloak action="{{ route('material-order-tickets.visibility.update', $ticket) }}" method="POST" class="mt-2">
                @csrf
                @method('PATCH')
                <label class="form-label">{{ __('material_orders.ticket_visible_to') }}</label>
                <select name="visible_user_ids[]" multiple class="js-select2 form-select">
                    @foreach($users as $user)
                        <option value="{{ $user->id }}" @selected($ticket->visibleUsers->contains('id', $user->id))>{{ $user->name }}</option>
                    @endforeach
                </select>
                <div class="flex items-center gap-2 mt-2">
                    <button type="submit" class="btn-primary btn-sm">{{ __('app.save') }}</button>
                    <button type="button" class="btn-secondary btn-sm" @click="editing = false">{{ __('app.cancel') }}</button>
                </div>
            </form>
        </div>
    @elseif($ticket->visibleUsers->isNotEmpty())
        <p class="text-xs text-slate-400">
            <i class="fa-solid fa-users"></i>
            {{ __('material_orders.ticket_shared_with') }}: {{ $ticket->visibleUsers->pluck('name')->join(', ') }}
        </p>
    @endif
</div>

<div class="card px-6 py-5 mb-5" x-data="{
        stocks: {{ $materials->mapWithKeys(fn ($m) => [$m->id => (float) ($m->stocks_sum_quantity ?? 0)])->toJson() }},
        selectedId: '',
        get selectedStock() { return this.stocks[this.selectedId] ?? null; },
    }">
    <h3 class="font-bold text-slate-700 mb-3">
        <i class="fa-solid fa-magnifying-glass text-amber-500 text-sm"></i>
        {{ __('material_orders.check_stock_title') }}
    </h3>
    <select class="js-select2 form-select" x-model="selectedId">
        <option value="">{{ __('app.select') }}</option>
        @foreach($materials as $material)
            <option value="{{ $material->id }}">{{ $material->localized_name }} ({{ $material->code }})</option>
        @endforeach
    </select>
    <p class="mt-3 text-sm text-slate-600" x-show="selectedId" x-cloak>
        {{ __('material_orders.check_stock_result') }}:
        <span class="font-bold text-slate-800" x-text="selectedStock !== null ? selectedStock.toFixed(2) : '—'"></span>
    </p>
</div>

<div class="card overflow-hidden mb-5">
    <div class="card-header">
        <h3 class="font-bold text-slate-700">{{ __('material_orders.ticket_items') }}</h3>
    </div>
    <div class="px-6 py-5">
        @if($ticket->items->isEmpty())
            <p class="text-sm text-slate-400">{{ __('material_orders.ticket_no_items') }}</p>
        @else
            <table class="w-full text-sm">
                <thead>
                    <tr class="text-start text-xs font-black text-slate-500 uppercase tracking-wider">
                        <th class="text-start py-1.5">{{ __('material_orders.ticket_item_material') }}</th>
                        <th class="text-start py-1.5">{{ __('material_orders.ticket_item_quantity') }}</th>
                        <th class="text-start py-1.5">{{ __('material_orders.ticket_item_price') }}</th>
                        <th class="text-start py-1.5">{{ __('material_orders.ticket_item_note') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach($ticket->items as $item)
                    <tr>
                        <td class="py-2 text-slate-700">{{ $item->material?->localized_name }} ({{ $item->material?->code }})</td>
                        <td class="py-2 font-bold text-slate-800" dir="ltr">{{ number_format($item->quantity, 3) }}</td>
                        <td class="py-2 text-slate-700" dir="ltr">{{ $item->price !== null ? number_format($item->price, 4) : '—' }}</td>
                        <td class="py-2 text-slate-500">{{ $item->note }}</td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>
</div>

<div class="card overflow-hidden">
    <div class="card-header">
        <h3 class="font-bold text-slate-700">{{ __('material_orders.quotes_title') }}</h3>
    </div>
    <div class="px-6 py-5">
        @if($ticket->quotes->isEmpty())
            <p class="text-sm text-slate-400 mb-4">{{ __('material_orders.quote_no_quotes') }}</p>
        @else
            <ul class="space-y-3 mb-5">
                @foreach($ticket->quotes as $quote)
                <li class="flex items-center justify-between border border-slate-100 rounded-xl px-4 py-3">
                    <div>
                        <p class="font-bold text-slate-800">{{ $quote->supplier?->localized_name }} — <span dir="ltr">{{ number_format($quote->amount, 3) }}</span></p>
                        <p class="text-xs text-slate-400">{{ __('material_orders.quote_added_by_on', ['user' => $quote->creator?->name, 'date' => $quote->created_at->format('Y-m-d')]) }}</p>
                        @if($quote->note)<p class="text-sm text-slate-600 mt-1">{{ $quote->note }}</p>@endif
                        @if($quote->file_url)<a href="{{ $quote->file_url }}" target="_blank" class="text-xs text-indigo-600 hover:underline"><i class="fa-solid fa-paperclip"></i> {{ __('material_orders.quote_file') }}</a>@endif
                    </div>
                    @if($ticket->isOpen() && Auth::user()->can('warehouse.purchase_orders.create'))
                    <form action="{{ route('material-order-tickets.quotes.convert', [$ticket, $quote]) }}" method="POST">
                        @csrf
                        <button type="submit" class="btn-primary btn-sm">
                            <i class="fa-solid fa-file-signature"></i>
                            {{ __('material_orders.quote_convert_to_po') }}
                        </button>
                    </form>
                    @endif
                </li>
                @endforeach
            </ul>
        @endif

        @if($ticket->isOpen())
        @can('warehouse.view')
        <form action="{{ route('material-order-tickets.quotes.store', $ticket) }}" method="POST" enctype="multipart/form-data" class="border-t border-slate-100 pt-5 grid grid-cols-1 sm:grid-cols-2 gap-4">
            @csrf
            <div>
                <label class="form-label">{{ __('material_orders.quote_supplier') }} <span class="text-rose-500">*</span></label>
                <select name="supplier_id" class="js-select2 form-select" required>
                    <option value="">{{ __('app.select') }}</option>
                    @foreach($suppliers as $supplier)
                        <option value="{{ $supplier->id }}">{{ $supplier->localized_name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="form-label">{{ __('material_orders.quote_amount') }} <span class="text-rose-500">*</span></label>
                <input type="number" name="amount" step="0.001" min="0" dir="ltr" class="form-input" required>
            </div>
            <div>
                <label class="form-label">{{ __('material_orders.quote_file') }}</label>
                <input type="file" name="file" class="form-input">
            </div>
            <div>
                <label class="form-label">{{ __('material_orders.quote_note') }}</label>
                <input type="text" name="note" class="form-input">
            </div>
            <div class="sm:col-span-2">
                <button type="submit" class="btn-primary">
                    <i class="fa-solid fa-plus"></i>
                    {{ __('material_orders.quote_add') }}
                </button>
            </div>
        </form>
        @endcan
        @endif
    </div>
</div>
@endsection
