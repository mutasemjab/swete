@extends('layouts.app')

@section('title', __('material_orders.external_tickets_title'))
@section('breadcrumb', __('material_orders.external_tickets_title'))

@section('content')
<div class="page-header">
    <div>
        <h1 class="page-title">{{ __('material_orders.external_tickets_title') }}</h1>
        @can('material_orders.view')
            <a class="btn-primary mt-3" href="{{ route('material-order-tickets.index', ['channel' => 'external', 'status' => 'open']) }}">{{ __('material_orders.routed_external') }}</a>
        @endcan
    </div>
</div>

<div class="card overflow-hidden">
    <div class="overflow-x-auto">
        <table class="w-full min-w-[1400px]">
            <thead class="bg-slate-50 border-b border-slate-100">
                <tr>
                    <th class="px-3 py-3.5 text-start text-xs font-black text-slate-500 uppercase tracking-wider">{{ __('material_orders.external_from_ticket') }}</th>
                    <th class="px-3 py-3.5 text-start text-xs font-black text-slate-500 uppercase tracking-wider">{{ __('material_orders.external_col_item') }}</th>
                    <th class="px-3 py-3.5 text-start text-xs font-black text-slate-500 uppercase tracking-wider">{{ __('material_orders.external_col_location') }}</th>
                    <th class="px-3 py-3.5 text-start text-xs font-black text-slate-500 uppercase tracking-wider">{{ __('material_orders.external_col_spare_part_name') }}</th>
                    <th class="px-3 py-3.5 text-start text-xs font-black text-slate-500 uppercase tracking-wider">{{ __('material_orders.external_col_part_number') }}</th>
                    <th class="px-3 py-3.5 text-start text-xs font-black text-slate-500 uppercase tracking-wider">{{ __('material_orders.external_col_list_price') }}</th>
                    <th class="px-3 py-3.5 text-start text-xs font-black text-slate-500 uppercase tracking-wider">{{ __('material_orders.external_col_qty') }}</th>
                    <th class="px-3 py-3.5 text-start text-xs font-black text-slate-500 uppercase tracking-wider">{{ __('material_orders.external_col_total') }}</th>
                    <th class="px-3 py-3.5 text-start text-xs font-black text-slate-500 uppercase tracking-wider">{{ __('material_orders.external_col_lead_time') }}</th>
                    <th class="px-3 py-3.5 text-start text-xs font-black text-slate-500 uppercase tracking-wider">{{ __('material_orders.external_col_sc') }}</th>
                    <th class="px-3 py-3.5 text-start text-xs font-black text-slate-500 uppercase tracking-wider">{{ __('material_orders.external_col_state') }}</th>
                    <th class="px-3 py-3.5"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($externalOrders as $row)
                @php($formId = 'ext-form-' . $row->id)
                <tr class="hover:bg-slate-50/50 transition-colors">
                    <td class="px-3 py-3 text-sm">
                        @if($row->ticket)
                            <a href="{{ route('material-order-tickets.show', $row->ticket) }}" class="text-indigo-600 font-bold hover:underline">{{ $row->ticket->number }}</a>
                        @endif
                        <form id="{{ $formId }}" action="{{ route('external-material-order-tickets.update', $row) }}" method="POST">@csrf @method('PATCH')</form>
                    </td>
                    <td class="px-3 py-2"><input form="{{ $formId }}" type="text" name="item" value="{{ $row->item }}" class="form-input !w-36 text-sm"></td>
                    <td class="px-3 py-2"><input form="{{ $formId }}" type="text" name="location" value="{{ $row->location }}" class="form-input !w-32 text-sm"></td>
                    <td class="px-3 py-2"><input form="{{ $formId }}" type="text" name="spare_part_name" value="{{ $row->spare_part_name }}" class="form-input !w-44 text-sm"></td>
                    <td class="px-3 py-2"><input form="{{ $formId }}" type="text" name="part_number" value="{{ $row->part_number }}" class="form-input !w-32 text-sm"></td>
                    <td class="px-3 py-2"><input form="{{ $formId }}" type="number" step="0.0001" min="0" name="list_price" value="{{ $row->list_price }}" class="form-input !w-24 text-sm"></td>
                    <td class="px-3 py-2"><input form="{{ $formId }}" type="number" step="0.001" min="0" name="qty" value="{{ $row->qty }}" class="form-input !w-20 text-sm"></td>
                    <td class="px-3 py-2"><input form="{{ $formId }}" type="number" step="0.0001" min="0" name="total" value="{{ $row->total }}" class="form-input !w-24 text-sm"></td>
                    <td class="px-3 py-2"><input form="{{ $formId }}" type="text" name="lead_time" value="{{ $row->lead_time }}" class="form-input !w-28 text-sm"></td>
                    <td class="px-3 py-2"><input form="{{ $formId }}" type="text" name="sc" value="{{ $row->sc }}" class="form-input !w-28 text-sm"></td>
                    <td class="px-3 py-2"><input form="{{ $formId }}" type="text" name="state" value="{{ $row->state }}" class="form-input !w-28 text-sm"></td>
                    <td class="px-3 py-2"><button type="submit" form="{{ $formId }}" class="btn-secondary btn-sm">{{ __('material_orders.external_save') }}</button></td>
                </tr>
                @empty
                <tr><td colspan="12" class="px-5 py-8 text-center text-slate-400">{{ __('material_orders.external_no_tickets') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
