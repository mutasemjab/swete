@extends('layouts.app')

@section('title', __('material_orders.tickets_list_title'))
@section('breadcrumb', __('material_orders.tickets_list_title'))

@section('content')
<div class="page-header">
    <div>
        <h1 class="page-title">{{ __('material_orders.tickets_list_title') }}</h1>
    </div>
    @can('tenders.purchase_request_reminders.create')
        <a class="btn-secondary" href="{{ route('purchase-request-reminders.create') }}"><i class="fa-solid fa-diagram-project"></i>{{ __('material_orders.project_request') }}</a>
    @endcan
    <a href="{{ route('material-order-tickets.create') }}"  class="btn-primary">
        <i class="fa-solid fa-plus"></i>
        {{ __('material_orders.nav_new_ticket') }}
    </a>
</div>

<div class="card px-6 py-4 mb-5">
    <form method="GET" class="flex items-center gap-3">
        <select name="channel" class="form-select !w-auto" onchange="this.form.submit()">
            <option value="">{{ __('material_orders.channel') }}</option>
            @foreach(['internal', 'external'] as $channel)
                <option value="{{ $channel }}" @selected(request('channel') === $channel)>{{ __('material_orders.'.$channel) }}</option>
            @endforeach
        </select>
        <select name="status"  class="form-select !w-auto" onchange="this.form.submit()">
            <option value="">{{ __('app.all') }}</option>
            @foreach(['open', 'converted', 'cancelled'] as $status)
                <option value="{{ $status }}" @selected(request('status') === $status)>{{ __('material_orders.ticket_status_' . $status) }}</option>
            @endforeach
        </select>
    </form>
</div>

<div class="card overflow-hidden">
    <div class="overflow-x-auto">
        <table class="w-full">
            <thead class="bg-slate-50 border-b border-slate-100">
                <tr>
                    <th class="px-5 py-3.5 text-start text-xs font-black text-slate-500 uppercase tracking-wider">{{ __('material_orders.ticket_number') }}</th>
                    <th class="px-5 py-3 text-start text-xs">{{ __('material_orders.channel') }}</th>
                    <th class="px-5 py-3.5 text-start text-xs font-black text-slate-500 uppercase tracking-wider">{{ __('material_orders.ticket_requester') }}</th>
                    <th class="px-5 py-3.5 text-start text-xs font-black text-slate-500 uppercase tracking-wider">{{ __('material_orders.ticket_project') }}</th>
                    <th class="px-5 py-3.5 text-start text-xs font-black text-slate-500 uppercase tracking-wider">{{ __('material_orders.ticket_date') }}</th>
                    <th class="px-5 py-3.5 text-start text-xs font-black text-slate-500 uppercase tracking-wider">{{ __('app.status') }}</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($tickets as $ticket)
                <tr class="hover:bg-slate-50/50 transition-colors cursor-pointer" onclick="window.location='{{ route('material-order-tickets.show', $ticket) }}'">
                    <td class="px-5 py-4 font-bold text-slate-800">{{ $ticket->number }}</td>
                    <td class="px-5 py-4">
                        @foreach($ticket->items->isEmpty() ? [$ticket->channel] : $ticket->items->pluck('channel')->unique() as $channel)
                            <span class="badge {{ $channel === 'internal' ? 'bg-indigo-100 text-indigo-700' : 'bg-amber-100 text-amber-700' }}">{{ __('material_orders.'.$channel) }}</span>
                        @endforeach
                    </td>
                    <td class="px-5 py-4 text-sm text-slate-600">{{ $ticket->requester?->name }}</td>
                    <td class="px-5 py-4 text-sm text-slate-500">{{ $ticket->project?->number ?? '—' }}</td>
                    <td class="px-5 py-4 text-sm text-slate-500">{{ $ticket->created_at->format('Y-m-d') }}</td>
                    <td class="px-5 py-4">
                        <span class="badge
                            @if($ticket->status === 'open') bg-amber-100 text-amber-700
                            @elseif($ticket->status === 'converted') bg-emerald-100 text-emerald-700
                            @else bg-slate-100 text-slate-600 @endif">
                            {{ __('material_orders.ticket_status_' . $ticket->status) }}
                        </span>
                    </td>
                </tr>
                @empty
                <tr><td colspan="6" class="px-5 py-8 text-center text-slate-400">{{ __('material_orders.no_tickets') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

{{ $tickets->links() }}
@endsection
