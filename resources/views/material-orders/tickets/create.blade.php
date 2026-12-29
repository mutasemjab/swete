@extends('layouts.app')

@section('title', __('material_orders.add_ticket_title'))
@section('breadcrumb', __('material_orders.add_ticket_title'))

@php($backUrl = \App\Support\BackNavigation::url())

@section('content')
<div class="page-header">
    <div>
        <h1 class="page-title">{{ __('material_orders.add_ticket_title') }}</h1>
        <p class="page-subtitle">{{ __('material_orders.add_ticket_subtitle') }}</p>
    </div>
    @can('tenders.purchase_request_reminders.create')
        <a href="{{ route('purchase-request-reminders.create') }}" class="btn-secondary"><i class="fa-solid fa-diagram-project"></i>{{ __('material_orders.project_request') }}</a>
    @endcan
    @include('components.back-link', ['url' => $backUrl])
</div>

<form action="{{ route('material-order-tickets.store') }}" method="POST" enctype="multipart/form-data"
      x-data="{
        items: {{ collect(old('items', []))->values()->toJson() }},
        addItem() { this.items.push({ material_id: '', quantity: '', price: '', note: '' }); this.$nextTick(() => window.initSelect2()); },
        removeItem(i) { this.items.splice(i, 1); },
      }"
      x-init="$nextTick(() => window.initSelect2())">
    @csrf
    <input type="hidden" name="back" value="{{ $backUrl }}">

    <div class="card mb-5">
        <div class="card-header">
            <h3 class="font-bold text-slate-700 flex items-center gap-2">
                <i class="fa-solid fa-cart-shopping text-amber-500 text-sm"></i>
                {{ __('material_orders.add_ticket_title') }}
            </h3>
        </div>
        <div class="px-6 py-5 space-y-5">
            @include('material-orders.tickets._channel')
            <div>
                <label class="form-label">{{ __('material_orders.ticket_description') }}</label>
                <textarea name="description" rows="3" class="form-input @error('description') is-invalid @enderror">{{ old('description') }}</textarea>
                <p class="text-xs text-slate-400 mt-1">{{ __('material_orders.ticket_description_hint') }}</p>
                @error('description')<p class="form-error"><i class="fa-solid fa-circle-exclamation"></i>{{ $message }}</p>@enderror
            </div>

            <div>
                <label class="form-label">{{ __('material_orders.ticket_project') }}</label>
                <select name="project_id" class="js-select2 form-select @error('project_id') is-invalid @enderror">
                    <option value="">{{ __('app.select') }}</option>
                    @foreach($projects as $project)
                        <option value="{{ $project->id }}" @selected(old('project_id') == $project->id)>{{ $project->number }} — {{ $project->localized_title }}</option>
                    @endforeach
                </select>
                <p class="text-xs text-slate-400 mt-1">{{ __('material_orders.ticket_project_hint') }}</p>
                @error('project_id')<p class="form-error"><i class="fa-solid fa-circle-exclamation"></i>{{ $message }}</p>@enderror
            </div>

            <div>
                <label class="form-label">{{ __('material_orders.ticket_price_quote') }}</label>
                <select name="price_quote_id" class="js-select2 form-select @error('price_quote_id') is-invalid @enderror">
                    <option value="">{{ __('app.select') }}</option>
                    @foreach($priceQuotes as $priceQuote)
                        <option value="{{ $priceQuote->id }}" @selected(old('price_quote_id') == $priceQuote->id)>{{ $priceQuote->number }} — {{ $priceQuote->customer?->name }}</option>
                    @endforeach
                </select>
                <p class="text-xs text-slate-400 mt-1">{{ __('material_orders.ticket_price_quote_hint') }}</p>
                @error('price_quote_id')<p class="form-error"><i class="fa-solid fa-circle-exclamation"></i>{{ $message }}</p>@enderror
            </div>

            <div>
                <label class="form-label">{{ __('material_orders.ticket_photo') }}</label>
                <input type="file" name="photo" accept="image/*" class="form-input @error('photo') is-invalid @enderror">
                @error('photo')<p class="form-error"><i class="fa-solid fa-circle-exclamation"></i>{{ $message }}</p>@enderror
            </div>

            <div>
                <label class="form-label">{{ __('material_orders.ticket_visible_to') }}</label>
                <select name="visible_user_ids[]" multiple class="js-select2 form-select">
                    @foreach($users as $user)
                        <option value="{{ $user->id }}" @selected(collect(old('visible_user_ids', []))->contains($user->id))>{{ $user->name }}</option>
                    @endforeach
                </select>
                <p class="text-xs text-slate-400 mt-1">{{ __('material_orders.ticket_visible_to_hint') }}</p>
            </div>
        </div>
    </div>

    <div class="card mb-5">
        <div class="card-header">
            <h3 class="font-bold text-slate-700 flex items-center gap-2">
                <i class="fa-solid fa-boxes-stacked text-amber-500 text-sm"></i>
                {{ __('material_orders.ticket_items') }}
            </h3>
            <button type="button" @click="addItem()" class="btn-secondary btn-sm">
                <i class="fa-solid fa-plus"></i>
                {{ __('material_orders.ticket_add_item') }}
            </button>
        </div>
        <div class="px-6 py-5">
            <template x-if="items.length === 0">
                <p class="text-sm text-slate-400">{{ __('material_orders.ticket_no_items') }}</p>
            </template>
            <div class="space-y-3">
                <template x-for="(row, index) in items" :key="index">
                    <div class="flex items-start gap-3">
                        <div class="flex-1">
                            <select :name="`items[${index}][material_id]`" x-model="row.material_id" class="js-select2 form-select" required>
                                <option value="">{{ __('material_orders.ticket_item_material') }}</option>
                                @foreach($materials as $material)
                                    <option value="{{ $material->id }}">{{ $material->localized_name }} ({{ $material->code }}) — {{ __('material_orders.ticket_item_stock') }}: {{ number_format($material->stocks_sum_quantity ?? 0, 2) }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="w-32">
                            <input type="number" :name="`items[${index}][quantity]`" x-model="row.quantity"
                                   step="0.001" min="0.001" dir="ltr" class="form-input" placeholder="{{ __('material_orders.ticket_item_quantity') }}" required>
                        </div>
                        <div class="w-36">
                            <input type="number" :name="`items[${index}][price]`" x-model="row.price"
                                   step="0.0001" min="0" dir="ltr" class="form-input" placeholder="{{ __('material_orders.ticket_item_price') }}">
                        </div>
                        <div class="flex-1">
                            <input type="text" :name="`items[${index}][note]`" x-model="row.note" class="form-input" placeholder="{{ __('material_orders.ticket_item_note') }}">
                        </div>
                        <button type="button" @click="removeItem(index)" class="p-2.5 text-slate-400 hover:text-rose-600 hover:bg-rose-50 rounded-lg transition-all">
                            <i class="fa-solid fa-trash text-sm"></i>
                        </button>
                    </div>
                </template>
            </div>
        </div>
    </div>

    <div class="flex items-center gap-3">
        <button type="submit" class="btn-primary">
            <i class="fa-solid fa-paper-plane"></i>
            {{ __('app.save') }}
        </button>
        <a href="{{ $backUrl }}" class="btn-secondary">{{ __('app.cancel') }}</a>
    </div>
</form>
@endsection
