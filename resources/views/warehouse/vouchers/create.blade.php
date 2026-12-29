@extends('layouts.app')

@section('title', __('warehouse.add_voucher_' . $type))
@section('breadcrumb', __('warehouse.add_voucher_' . $type))

@php($backUrl = \App\Support\BackNavigation::url(['type' => $type], 'warehouse.vouchers.index'))

@section('content')
<div class="page-header">
    <div>
        <h1 class="page-title">{{ __('warehouse.add_voucher_' . $type) }}</h1>
        <p class="page-subtitle">{{ __('warehouse.voucher_type_' . $type) }}</p>
    </div>
    @include('components.back-link', ['url' => $backUrl])
</div>

@php($prefill ??= null)
<form action="{{ route('warehouse.vouchers.store', ['type' => $type]) }}" method="POST"
      x-data="{
        warehouseId: '{{ old('warehouse_id', $prefill['warehouse_id'] ?? '') }}',
        items: {{ $prefill ? $prefill['items']->map(fn ($i) => array_merge(['unit_cost' => '', 'notes' => ''], $i))->toJson() : "[{ material_id: '', quantity: '', unit_cost: '', notes: '' }]" }},
        addItem() { this.items.push({ material_id: '', quantity: '', unit_cost: '', notes: '' }); },
        removeItem(i) { if (this.items.length > 1) this.items.splice(i, 1); },
        materialStocks: {{ $materialStocks->toJson() }},
        systemQty(item) { return this.materialStocks[item.material_id + '-' + this.warehouseId] ?? 0; },
        variance(item) { return (parseFloat(item.quantity) || 0) - this.systemQty(item); },
        fmt(n) { return Number(n).toLocaleString('en-US', { minimumFractionDigits: 3, maximumFractionDigits: 3 }); },
      }">
    @csrf
    <input type="hidden" name="back" value="{{ $backUrl }}">
    @if($prefill['project_id'] ?? null)
        <input type="hidden" name="project_id" value="{{ $prefill['project_id'] }}">
    @endif

    <div class="card mb-5">
        <div class="card-header">
            <h3 class="font-bold text-slate-700 flex items-center gap-2">
                <i class="fa-solid fa-file-lines text-emerald-500 text-sm"></i>
                {{ __('warehouse.voucher_type_' . $type) }}
            </h3>
        </div>
        <div class="px-6 py-5 grid grid-cols-1 sm:grid-cols-2 gap-5">
            <div>
                <label class="form-label">
                    {{ $type === 'transfer' ? __('warehouse.voucher_source_warehouse') : __('warehouse.voucher_warehouse') }}
                    <span class="text-rose-500">*</span>
                </label>
                <select name="warehouse_id" x-model="warehouseId" class="form-select @error('warehouse_id') is-invalid @enderror">
                    <option value="">{{ __('app.select') }}</option>
                    @foreach($warehouses as $warehouse)
                        <option value="{{ $warehouse->id }}" @selected(old('warehouse_id') == $warehouse->id)>{{ $warehouse->localized_name }}</option>
                    @endforeach
                </select>
                @error('warehouse_id')<p class="form-error"><i class="fa-solid fa-circle-exclamation"></i>{{ $message }}</p>@enderror
            </div>

            @if($type === 'issue')
            <div>
                <label class="form-label">{{ __('warehouse.voucher_customer') }}</label>
                <select name="customer_id" class="js-select2 form-select @error('customer_id') is-invalid @enderror">
                    <option value="">{{ __('app.select') }}</option>
                    @foreach($customers as $customer)
                        <option value="{{ $customer->id }}" @selected(old('customer_id') == $customer->id)>{{ $customer->localized_name }}</option>
                    @endforeach
                </select>
                @error('customer_id')<p class="form-error"><i class="fa-solid fa-circle-exclamation"></i>{{ $message }}</p>@enderror
            </div>
            @endif

            @if($type === 'transfer')
            <div>
                <label class="form-label">{{ __('warehouse.voucher_destination_warehouse') }} <span class="text-rose-500">*</span></label>
                <select name="destination_warehouse_id" class="form-select @error('destination_warehouse_id') is-invalid @enderror">
                    <option value="">{{ __('app.select') }}</option>
                    @foreach($warehouses as $warehouse)
                        <option value="{{ $warehouse->id }}" @selected(old('destination_warehouse_id', $prefill['destination_warehouse_id'] ?? '') == $warehouse->id)>{{ $warehouse->localized_name }}</option>
                    @endforeach
                </select>
                @error('destination_warehouse_id')<p class="form-error"><i class="fa-solid fa-circle-exclamation"></i>{{ $message }}</p>@enderror
            </div>
            @endif

            <div>
                <label class="form-label">{{ __('warehouse.voucher_date') }} <span class="text-rose-500">*</span></label>
                <input type="date" name="date" value="{{ old('date', now()->toDateString()) }}"
                       class="form-input @error('date') is-invalid @enderror">
                @error('date')<p class="form-error"><i class="fa-solid fa-circle-exclamation"></i>{{ $message }}</p>@enderror
            </div>

            <div>
                <label class="form-label">{{ __('warehouse.voucher_reference_no') }}</label>
                <input type="text" name="reference_no" value="{{ old('reference_no', $prefill['reference_no'] ?? '') }}" dir="ltr"
                       class="form-input @error('reference_no') is-invalid @enderror">
                @error('reference_no')<p class="form-error"><i class="fa-solid fa-circle-exclamation"></i>{{ $message }}</p>@enderror
            </div>

            <div class="sm:col-span-2">
                <label class="form-label">{{ __('warehouse.voucher_notes') }}</label>
                <textarea name="notes" rows="2" class="form-input @error('notes') is-invalid @enderror">{{ old('notes') }}</textarea>
                @error('notes')<p class="form-error"><i class="fa-solid fa-circle-exclamation"></i>{{ $message }}</p>@enderror
            </div>
        </div>
    </div>

    <div class="card mb-5">
        <div class="card-header">
            <h3 class="font-bold text-slate-700 flex items-center gap-2">
                <i class="fa-solid fa-list text-emerald-500 text-sm"></i>
                {{ __('warehouse.voucher_items') }}
            </h3>
            <button type="button" @click="addItem()" class="btn-secondary btn-sm">
                <i class="fa-solid fa-plus"></i>
                {{ __('warehouse.voucher_add_item') }}
            </button>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full">
                <thead class="bg-slate-50 border-b border-slate-100">
                    <tr>
                        <th class="px-5 py-3 text-start text-xs font-black text-slate-500 uppercase tracking-wider">{{ __('warehouse.voucher_item_material') }}</th>
                        @if($type === 'stocktake')
                        <th class="px-5 py-3 text-start text-xs font-black text-slate-500 uppercase tracking-wider w-28">{{ __('warehouse.voucher_item_system_quantity') }}</th>
                        <th class="px-5 py-3 text-start text-xs font-black text-slate-500 uppercase tracking-wider w-32">{{ __('warehouse.voucher_item_counted_quantity') }}</th>
                        <th class="px-5 py-3 text-start text-xs font-black text-slate-500 uppercase tracking-wider w-28">{{ __('warehouse.voucher_item_variance') }}</th>
                        @else
                        <th class="px-5 py-3 text-start text-xs font-black text-slate-500 uppercase tracking-wider w-32">{{ __('warehouse.voucher_item_quantity') }}</th>
                        @endif
                        @if(in_array($type, ['receipt', 'transfer']))
                        <th class="px-5 py-3 text-start text-xs font-black text-slate-500 uppercase tracking-wider w-36">{{ __('warehouse.voucher_item_unit_cost') }}</th>
                        @endif
                        <th class="px-5 py-3 text-start text-xs font-black text-slate-500 uppercase tracking-wider">{{ __('warehouse.voucher_item_notes') }}</th>
                        <th class="px-5 py-3 w-10"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <template x-for="(item, index) in items" :key="index">
                        <tr>
                            <td class="px-5 py-2.5">
                                <select :name="`items[${index}][material_id]`" x-model="item.material_id" class="form-select" required>
                                    <option value="">{{ __('app.select') }}</option>
                                    @foreach($materials as $material)
                                        <option value="{{ $material->id }}">{{ $material->localized_name }} ({{ $material->code }})</option>
                                    @endforeach
                                </select>
                            </td>
                            @if($type === 'stocktake')
                            <td class="px-5 py-2.5 text-slate-600" dir="ltr" x-text="fmt(systemQty(item))"></td>
                            <td class="px-5 py-2.5">
                                <input type="number" :name="`items[${index}][quantity]`" x-model="item.quantity"
                                       step="0.001" min="0" dir="ltr" class="form-input" required>
                            </td>
                            <td class="px-5 py-2.5 font-bold" dir="ltr"
                                :class="variance(item) > 0 ? 'text-emerald-600' : (variance(item) < 0 ? 'text-rose-600' : 'text-slate-400')"
                                x-text="(variance(item) > 0 ? '+' : '') + fmt(variance(item))"></td>
                            @else
                            <td class="px-5 py-2.5">
                                <input type="number" :name="`items[${index}][quantity]`" x-model="item.quantity"
                                       step="0.001" min="0.001" dir="ltr" class="form-input" required>
                            </td>
                            @endif
                            @if(in_array($type, ['receipt', 'transfer']))
                            <td class="px-5 py-2.5">
                                <input type="number" :name="`items[${index}][unit_cost]`" x-model="item.unit_cost"
                                       step="0.0001" min="0" dir="ltr" class="form-input">
                            </td>
                            @endif
                            <td class="px-5 py-2.5">
                                <input type="text" :name="`items[${index}][notes]`" x-model="item.notes" class="form-input">
                            </td>
                            <td class="px-5 py-2.5 text-center">
                                <button type="button" @click="removeItem(index)" title="{{ __('warehouse.voucher_remove_item') }}"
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

    <div class="flex items-center gap-3">
        <button type="submit" class="btn-primary">
            <i class="fa-solid fa-floppy-disk"></i>
            {{ __('warehouse.add_voucher_' . $type) }}
        </button>
        <a href="{{ $backUrl }}" class="btn-secondary">{{ __('app.cancel') }}</a>
    </div>
</form>
@endsection
