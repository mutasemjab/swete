@extends('layouts.app')
@section('title', __('maintenance.notifications'))
@section('breadcrumb', __('maintenance.notifications'))
@section('content')
<h1 class="page-title mb-5">{{ __('maintenance.notifications') }}</h1>
@forelse($notifications as $notification)
<div class="card p-5 mb-3 flex justify-between gap-4 {{ $notification->read_at ? '' : 'border-indigo-300' }}">
    <div><p>{{ $notification->message }}</p><small>{{ $notification->created_at->format('Y-m-d H:i') }}</small>
    @if(isset($notification->data['x8_id']) && auth()->user()->can('x8.view'))
    <a class="text-indigo-600" href="{{ route('x8.show', $notification->data['x8_id']) }}">{{ $notification->data['number'] }}</a>
    @elseif(isset($notification->data['project_id']))
    <a class="text-indigo-600" href="{{ route('projects.show', $notification->data['project_id']) }}">{{ __('tenders.project') }}</a>
    @elseif(isset($notification->data['report_id']))
    <a class="text-indigo-600" href="{{ route('maintenance-reports.discussion', $notification->data['report_id']) }}">{{ __('maintenance.report_discussion') }}</a>
    @elseif(isset($notification->data['contract_id']) && auth()->user()->can('maintenance.view'))
    <a class="text-indigo-600" href="{{ route('maintenance-contracts.show', $notification->data['contract_id']) }}">{{ __('maintenance.contract') }}</a>
    @elseif(isset($notification->data['external_order_id']) && (auth()->user()->can('material_orders.external.view') || auth()->user()->can('warehouse.view')))
    <a class="text-indigo-600" href="{{ route('external-material-order-tickets.index') }}">{{ __('material_orders.nav_external_tickets') }}</a>
    @elseif(isset($notification->data['ticket_id']) && auth()->user()->can('material_orders.view'))
    <a class="text-indigo-600" href="{{ route('material-order-tickets.show', $notification->data['ticket_id']) }}">{{ __('material_orders.nav_tickets') }}</a>
    @endif</div>
    @unless($notification->read_at)<form method="POST" action="{{ route('maintenance-notifications.read', $notification) }}">@csrf<button class="btn-secondary">{{ __('maintenance.mark_read') }}</button></form>@endunless
</div>
@empty
<p>{{ __('maintenance.no_notifications') }}</p>
@endforelse
{{ $notifications->links() }}
@endsection
