@extends('layouts.app')

@section('title', __('approvals.my_approvals'))
@section('breadcrumb', __('approvals.my_approvals'))

@section('content')
<div x-data="{ tab: '{{ $tab === 'by_me' ? 'by_me' : 'for_me' }}' }">

    <div class="page-header">
        <div>
            <h1 class="page-title">{{ __('approvals.my_approvals') }}</h1>
            <p class="page-subtitle">{{ __('approvals.my_approvals_subtitle') }}</p>
        </div>
    </div>

    {{-- Tabs --}}
    <div class="flex gap-2 mb-6">
        <button type="button" @click="tab = 'for_me'"
                class="px-4 py-2.5 rounded-xl text-sm font-bold transition-all"
                :class="tab === 'for_me' ? 'bg-indigo-600 text-white shadow-sm' : 'bg-white text-slate-600 border border-slate-200 hover:bg-slate-50'">
            {{ __('approvals.tab_for_me') }}
            @php $forMeTotal = $pendingForMe->count() + $pendingPurchaseRequestApprovals->count() + $pendingReminders->count() + $pendingMaterialApprovals->count() + $pendingRequestedMaterialApprovals->count() + $pendingMaintenanceRequests->count() + $pendingVisitClassifications->count(); @endphp
            @if($forMeTotal)
                <span class="ms-1.5 px-1.5 py-0.5 rounded-md text-[11px]" :class="tab === 'for_me' ? 'bg-white/20' : 'bg-rose-100 text-rose-600'">{{ $forMeTotal }}</span>
            @endif
        </button>
        <button type="button" @click="tab = 'by_me'"
                class="px-4 py-2.5 rounded-xl text-sm font-bold transition-all"
                :class="tab === 'by_me' ? 'bg-indigo-600 text-white shadow-sm' : 'bg-white text-slate-600 border border-slate-200 hover:bg-slate-50'">
            {{ __('approvals.tab_by_me') }}
        </button>
    </div>

    {{-- Pending for me --}}
    <div x-show="tab === 'for_me'">

        @if($pendingPurchaseRequestApprovals->isNotEmpty())
        <div class="card overflow-hidden mb-5">
            <div class="card-header">
                <h3 class="font-bold text-slate-700">{{ __('approvals.pending_purchase_requests') }}</h3>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full">
                    <thead class="bg-slate-50 border-b border-slate-100">
                        <tr>
                            <th class="px-5 py-3.5 text-start text-xs font-black text-slate-500 uppercase tracking-wider">{{ __('approvals.item') }}</th>
                            <th class="px-5 py-3.5 text-start text-xs font-black text-slate-500 uppercase tracking-wider">{{ __('approvals.requested_by') }}</th>
                            <th class="px-5 py-3.5 text-start text-xs font-black text-slate-500 uppercase tracking-wider">{{ __('approvals.requested_at') }}</th>
                            <th class="px-5 py-3.5 text-end text-xs font-black text-slate-500 uppercase tracking-wider">{{ __('app.actions') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach($pendingPurchaseRequestApprovals as $prApproval)
                        @php $pr = $prApproval->purchaseRequest; @endphp
                        <tr class="hover:bg-slate-50/50 transition-colors">
                            <td class="px-5 py-4 font-bold text-slate-800">
                                <a href="{{ route('purchase-requests.show', $pr) }}" class="hover:text-indigo-600 hover:underline">{{ $pr->number }}</a>
                            </td>
                            <td class="px-5 py-4 text-sm text-slate-600">{{ $pr->creator?->name }}</td>
                            <td class="px-5 py-4 text-sm text-slate-500">{{ $prApproval->created_at->diffForHumans() }}</td>
                            <td class="px-5 py-4">
                                <div class="flex items-center justify-end gap-2">
                                    <form action="{{ route('purchase-requests.approve', $pr) }}" method="POST">
                                        @csrf
                                        <button type="submit" class="btn-primary btn-sm">
                                            <i class="fa-solid fa-check"></i> {{ __('approvals.approve') }}
                                        </button>
                                    </form>
                                    <form action="{{ route('purchase-requests.reject', $pr) }}" method="POST">
                                        @csrf
                                        <button type="submit" class="btn-danger btn-sm">
                                            <i class="fa-solid fa-xmark"></i> {{ __('approvals.reject') }}
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
        @endif

        @if($pendingReminders->isNotEmpty())
        <div class="card overflow-hidden mb-5">
            <div class="card-header">
                <h3 class="font-bold text-slate-700">{{ __('approvals.pending_purchase_request_reminders') }}</h3>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full">
                    <thead class="bg-slate-50 border-b border-slate-100">
                        <tr>
                            <th class="px-5 py-3.5 text-start text-xs font-black text-slate-500 uppercase tracking-wider">{{ __('tenders.project') }}</th>
                            <th class="px-5 py-3.5 text-start text-xs font-black text-slate-500 uppercase tracking-wider">{{ __('approvals.requested_by') }}</th>
                            <th class="px-5 py-3.5 text-start text-xs font-black text-slate-500 uppercase tracking-wider">{{ __('approvals.requested_at') }}</th>
                            <th class="px-5 py-3.5 text-end text-xs font-black text-slate-500 uppercase tracking-wider">{{ __('app.actions') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach($pendingReminders as $reminder)
                        <tr class="hover:bg-slate-50/50 transition-colors">
                            <td class="px-5 py-4 font-bold text-slate-800">
                                <a href="{{ route('purchase-request-reminders.show', $reminder) }}" class="hover:text-indigo-600 hover:underline">{{ $reminder->project?->number }} — {{ $reminder->project?->localized_title }}</a>
                            </td>
                            <td class="px-5 py-4 text-sm text-slate-600">{{ $reminder->requester?->name }}</td>
                            <td class="px-5 py-4 text-sm text-slate-500">{{ $reminder->created_at->diffForHumans() }}</td>
                            <td class="px-5 py-4">
                                <div class="flex items-center justify-end gap-2">
                                    <a href="{{ route('purchase-request-reminders.show', $reminder) }}" class="btn-secondary btn-sm">
                                        <i class="fa-solid fa-eye"></i> {{ __('app.view') }}
                                    </a>
                                    <a href="{{ route('purchase-requests.create', ['reminder_id' => $reminder->id]) }}" class="btn-primary btn-sm">
                                        <i class="fa-solid fa-plus"></i> {{ __('tenders.reminder_create_pr') }}
                                    </a>
                                </div>
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
        @endif

        @if($pendingMaterialApprovals->isNotEmpty())
        <div class="card overflow-hidden mb-5">
            <div class="card-header">
                <h3 class="font-bold text-slate-700">{{ __('maintenance.pending_material_approvals') }}</h3>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full">
                    <thead class="bg-slate-50 border-b border-slate-100">
                        <tr>
                            <th class="px-5 py-3.5 text-start text-xs font-black text-slate-500 uppercase tracking-wider">{{ __('maintenance.report_number') }}</th>
                            <th class="px-5 py-3.5 text-start text-xs font-black text-slate-500 uppercase tracking-wider">{{ __('maintenance.report_customer') }}</th>
                            <th class="px-5 py-3.5 text-start text-xs font-black text-slate-500 uppercase tracking-wider">{{ __('approvals.requested_at') }}</th>
                            <th class="px-5 py-3.5 text-end text-xs font-black text-slate-500 uppercase tracking-wider">{{ __('app.actions') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach($pendingMaterialApprovals as $matApproval)
                        @php $mr = $matApproval->report; @endphp
                        <tr class="hover:bg-slate-50/50 transition-colors">
                            <td class="px-5 py-4 font-bold text-slate-800">
                                <a href="{{ route('maintenance-reports.show', $mr) }}" class="hover:text-indigo-600 hover:underline">{{ $mr->number }}</a>
                            </td>
                            <td class="px-5 py-4 text-sm text-slate-600">{{ $mr->customer?->localized_name }}</td>
                            <td class="px-5 py-4 text-sm text-slate-500">{{ $matApproval->created_at->diffForHumans() }}</td>
                            <td class="px-5 py-4">
                                <div class="flex items-center justify-end gap-2">
                                    <form action="{{ route('maintenance-reports.approve-materials', $mr) }}" method="POST">
                                        @csrf
                                        <button type="submit" class="btn-primary btn-sm">
                                            <i class="fa-solid fa-check"></i> {{ __('approvals.approve') }}
                                        </button>
                                    </form>
                                    <form action="{{ route('maintenance-reports.reject-materials', $mr) }}" method="POST">
                                        @csrf
                                        <button type="submit" class="btn-danger btn-sm">
                                            <i class="fa-solid fa-xmark"></i> {{ __('approvals.reject') }}
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
        @endif

        @if($pendingRequestedMaterialApprovals->isNotEmpty())
        <div class="card overflow-hidden mb-5">
            <div class="card-header">
                <h3 class="font-bold text-slate-700">{{ __('maintenance.pending_requested_material_approvals') }}</h3>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full">
                    <thead class="bg-slate-50 border-b border-slate-100">
                        <tr>
                            <th class="px-5 py-3.5 text-start text-xs font-black text-slate-500 uppercase tracking-wider">{{ __('maintenance.report_number') }}</th>
                            <th class="px-5 py-3.5 text-start text-xs font-black text-slate-500 uppercase tracking-wider">{{ __('maintenance.report_customer') }}</th>
                            <th class="px-5 py-3.5 text-start text-xs font-black text-slate-500 uppercase tracking-wider">{{ __('approvals.requested_at') }}</th>
                            <th class="px-5 py-3.5 text-end text-xs font-black text-slate-500 uppercase tracking-wider">{{ __('app.actions') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach($pendingRequestedMaterialApprovals as $reqApproval)
                        @php $mr = $reqApproval->report; @endphp
                        <tr class="hover:bg-slate-50/50 transition-colors">
                            <td class="px-5 py-4 font-bold text-slate-800">
                                <a href="{{ route('maintenance-reports.show', $mr) }}" class="hover:text-indigo-600 hover:underline">{{ $mr->number }}</a>
                            </td>
                            <td class="px-5 py-4 text-sm text-slate-600">{{ $mr->customer?->localized_name }}</td>
                            <td class="px-5 py-4 text-sm text-slate-500">{{ $reqApproval->created_at->diffForHumans() }}</td>
                            <td class="px-5 py-4">
                                <div class="flex items-center justify-end gap-2">
                                    <form action="{{ route('maintenance-reports.approve-requested-materials', $mr) }}" method="POST">
                                        @csrf
                                        <button type="submit" class="btn-primary btn-sm">
                                            <i class="fa-solid fa-check"></i> {{ __('approvals.approve') }}
                                        </button>
                                    </form>
                                    <form action="{{ route('maintenance-reports.reject-requested-materials', $mr) }}" method="POST">
                                        @csrf
                                        <button type="submit" class="btn-danger btn-sm">
                                            <i class="fa-solid fa-xmark"></i> {{ __('approvals.reject') }}
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
        @endif

        @if($pendingMaintenanceRequests->isNotEmpty())
        <div class="card overflow-hidden mb-5">
            <div class="card-header">
                <h3 class="font-bold text-slate-700">{{ __('approvals.pending_maintenance_requests') }}</h3>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full">
                    <thead class="bg-slate-50 border-b border-slate-100">
                        <tr>
                            <th class="px-5 py-3.5 text-start text-xs font-black text-slate-500 uppercase tracking-wider">{{ __('maintenance.report_customer') }}</th>
                            <th class="px-5 py-3.5 text-start text-xs font-black text-slate-500 uppercase tracking-wider">{{ __('maintenance.request_description') }}</th>
                            <th class="px-5 py-3.5 text-start text-xs font-black text-slate-500 uppercase tracking-wider">{{ __('maintenance.request_preferred_date') }}</th>
                            <th class="px-5 py-3.5 text-start text-xs font-black text-slate-500 uppercase tracking-wider">{{ __('maintenance.request_photo') }}</th>
                            <th class="px-5 py-3.5 text-start text-xs font-black text-slate-500 uppercase tracking-wider">{{ __('approvals.requested_at') }}</th>
                            <th class="px-5 py-3.5 text-end text-xs font-black text-slate-500 uppercase tracking-wider">{{ __('app.actions') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach($pendingMaintenanceRequests as $maintenanceRequest)
                        <tr class="hover:bg-slate-50/50 transition-colors">
                            <td class="px-5 py-4 font-bold text-slate-800">{{ $maintenanceRequest->customer?->localized_name }}</td>
                            <td class="px-5 py-4 text-sm text-slate-600">{{ \Illuminate\Support\Str::limit($maintenanceRequest->description, 80) }}</td>
                            <td class="px-5 py-4 text-sm text-slate-500" dir="ltr">{{ $maintenanceRequest->preferred_date?->format('Y-m-d') ?? '—' }}</td>
                            <td class="px-5 py-4">
                                @if($maintenanceRequest->photo_url)
                                    <a href="{{ $maintenanceRequest->photo_url }}" target="_blank" class="text-teal-600 font-bold text-sm hover:underline">
                                        <i class="fa-solid fa-image"></i> {{ __('maintenance.request_view_photo') }}
                                    </a>
                                @else
                                    <span class="text-slate-400 text-sm">—</span>
                                @endif
                            </td>
                            <td class="px-5 py-4 text-sm text-slate-500">{{ $maintenanceRequest->created_at->diffForHumans() }}</td>
                            <td class="px-5 py-4">
                                <div class="flex items-center justify-end gap-2">
                                    <form action="{{ route('maintenance-requests.approve', $maintenanceRequest) }}" method="POST">
                                        @csrf
                                        <button type="submit" class="btn-primary btn-sm">
                                            <i class="fa-solid fa-check"></i> {{ __('approvals.approve') }}
                                        </button>
                                    </form>
                                    <form action="{{ route('maintenance-requests.reject', $maintenanceRequest) }}" method="POST">
                                        @csrf
                                        <button type="submit" class="btn-danger btn-sm">
                                            <i class="fa-solid fa-xmark"></i> {{ __('approvals.reject') }}
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
        @endif

        @if($pendingVisitClassifications->isNotEmpty())
        <div class="card overflow-hidden mb-5">
            <div class="card-header">
                <h3 class="font-bold text-slate-700">{{ __('approvals.pending_visit_classifications') }}</h3>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full">
                    <thead class="bg-slate-50 border-b border-slate-100">
                        <tr>
                            <th class="px-5 py-3.5 text-start text-xs font-black text-slate-500 uppercase tracking-wider">{{ __('maintenance.report_customer') }}</th>
                            <th class="px-5 py-3.5 text-start text-xs font-black text-slate-500 uppercase tracking-wider">{{ __('maintenance.visit_signed_at') }}</th>
                            <th class="px-5 py-3.5 text-end text-xs font-black text-slate-500 uppercase tracking-wider">{{ __('app.actions') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach($pendingVisitClassifications as $visit)
                        <tr class="hover:bg-slate-50/50 transition-colors">
                            <td class="px-5 py-4 font-bold text-slate-800">{{ $visit->customer?->localized_name }}</td>
                            <td class="px-5 py-4 text-sm text-slate-500">{{ $visit->signed_at?->diffForHumans() }}</td>
                            <td class="px-5 py-4">
                                <div class="flex items-center justify-end gap-2">
                                    <a href="{{ route('maintenance-visits.show', $visit) }}" class="btn-primary btn-sm">
                                        <i class="fa-solid fa-tags"></i> {{ __('maintenance.visit_classify') }}
                                    </a>
                                </div>
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
        @endif

    <div class="card overflow-hidden">
        @if($pendingForMe->isEmpty())
            <div class="flex flex-col items-center justify-center py-20 text-center">
                <div class="w-20 h-20 bg-slate-100 rounded-3xl flex items-center justify-center mb-5">
                    <i class="fa-solid fa-clipboard-check text-slate-400 text-3xl"></i>
                </div>
                <p class="text-slate-800 font-bold text-lg">{{ __('approvals.no_pending_for_me') }}</p>
            </div>
        @else
            <div class="overflow-x-auto">
                <table class="w-full">
                    <thead class="bg-slate-50 border-b border-slate-100">
                        <tr>
                            <th class="px-5 py-3.5 text-start text-xs font-black text-slate-500 uppercase tracking-wider">{{ __('approvals.item') }}</th>
                            <th class="px-5 py-3.5 text-start text-xs font-black text-slate-500 uppercase tracking-wider">{{ __('approvals.requested_by') }}</th>
                            <th class="px-5 py-3.5 text-start text-xs font-black text-slate-500 uppercase tracking-wider hidden md:table-cell">{{ __('approvals.note') }}</th>
                            <th class="px-5 py-3.5 text-start text-xs font-black text-slate-500 uppercase tracking-wider">{{ __('approvals.requested_at') }}</th>
                            <th class="px-5 py-3.5 text-end text-xs font-black text-slate-500 uppercase tracking-wider">{{ __('app.actions') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach($pendingForMe as $approval)
                        <tr class="hover:bg-slate-50/50 transition-colors">
                            <td class="px-5 py-4 font-bold text-slate-800">{{ $approval->approvable_label }}</td>
                            <td class="px-5 py-4 text-sm text-slate-600">{{ $approval->requester?->name }}</td>
                            <td class="px-5 py-4 text-sm text-slate-500 hidden md:table-cell">{{ $approval->note ?? '—' }}</td>
                            <td class="px-5 py-4 text-sm text-slate-500">{{ $approval->created_at->diffForHumans() }}</td>
                            <td class="px-5 py-4">
                                <div class="flex items-center justify-end gap-2">
                                    <form action="{{ route('approvals.approve', $approval) }}" method="POST">
                                        @csrf
                                        <button type="submit" class="btn-primary btn-sm">
                                            <i class="fa-solid fa-check"></i> {{ __('approvals.approve') }}
                                        </button>
                                    </form>
                                    <form action="{{ route('approvals.reject', $approval) }}" method="POST">
                                        @csrf
                                        <button type="submit" class="btn-danger btn-sm">
                                            <i class="fa-solid fa-xmark"></i> {{ __('approvals.reject') }}
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    </div>

    {{-- Submitted by me --}}
    <div x-show="tab === 'by_me'" class="card overflow-hidden">
        @if($submittedByMe->isEmpty())
            <div class="flex flex-col items-center justify-center py-20 text-center">
                <div class="w-20 h-20 bg-slate-100 rounded-3xl flex items-center justify-center mb-5">
                    <i class="fa-solid fa-paper-plane text-slate-400 text-3xl"></i>
                </div>
                <p class="text-slate-800 font-bold text-lg">{{ __('approvals.no_submitted_by_me') }}</p>
            </div>
        @else
            <div class="overflow-x-auto">
                <table class="w-full">
                    <thead class="bg-slate-50 border-b border-slate-100">
                        <tr>
                            <th class="px-5 py-3.5 text-start text-xs font-black text-slate-500 uppercase tracking-wider">{{ __('approvals.item') }}</th>
                            <th class="px-5 py-3.5 text-start text-xs font-black text-slate-500 uppercase tracking-wider">{{ __('approvals.requested_to') }}</th>
                            <th class="px-5 py-3.5 text-start text-xs font-black text-slate-500 uppercase tracking-wider">{{ __('app.status') }}</th>
                            <th class="px-5 py-3.5 text-start text-xs font-black text-slate-500 uppercase tracking-wider hidden md:table-cell">{{ __('approvals.decision_note') }}</th>
                            <th class="px-5 py-3.5 text-start text-xs font-black text-slate-500 uppercase tracking-wider">{{ __('approvals.requested_at') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach($submittedByMe as $approval)
                        <tr class="hover:bg-slate-50/50 transition-colors">
                            <td class="px-5 py-4 font-bold text-slate-800">{{ $approval->approvable_label }}</td>
                            <td class="px-5 py-4 text-sm text-slate-600">{{ $approval->approver?->name }}</td>
                            <td class="px-5 py-4">
                                @include('components.approval-badge', ['status' => $approval->status])
                                @if($approval->approvable instanceof \App\Models\PendingAction && $approval->approvable->status === 'failed')
                                    <span class="badge bg-rose-100 text-rose-700 ms-1" title="{{ $approval->approvable->error_message }}">
                                        <i class="fa-solid fa-triangle-exclamation"></i> {{ __('approvals.action_failed') }}
                                    </span>
                                @endif
                            </td>
                            <td class="px-5 py-4 text-sm text-slate-500 hidden md:table-cell">{{ $approval->decision_note ?? '—' }}</td>
                            <td class="px-5 py-4 text-sm text-slate-500">{{ $approval->created_at->diffForHumans() }}</td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

</div>
@endsection
