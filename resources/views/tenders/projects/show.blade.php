@extends('layouts.app')

@section('title', $project->number)
@section('breadcrumb', $project->number)

@section('content')
@php
    // Shared across every mutating control on this page — every one of them is gated by this
    // AND $project->is_current, never by is_current alone (a viewer without edit rights should
    // never see a button that would 403 on click).
    $canEditProject = auth()->user()->can('projects.edit') || auth()->user()->can('tenders.projects.edit');
@endphp
<div class="page-header">
    <div>
        <h1 class="page-title flex items-center gap-3">
            {{ $project->number }}
            @php $statusColor = ['active' => 'emerald', 'under_review' => 'amber', 'completed' => 'indigo', 'cancelled' => 'slate'][$project->status] ?? 'slate'; @endphp
            <span class="badge bg-{{ $statusColor }}-100 text-{{ $statusColor }}-700">{{ __('tenders.project_status_' . $project->status) }}</span>
            @unless($project->is_current)
                <span class="badge bg-slate-100 text-slate-500">{{ __('tenders.project_old_version_banner') }}</span>
            @endunless
        </h1>
        <p class="page-subtitle">{{ $project->localized_title }}</p>
        @if($project->review_reason)
            <p class="text-sm text-amber-600 mt-2"><i class="fa-solid fa-triangle-exclamation"></i> {{ __('tenders.project_review_reason_notice') }} {{ $project->review_reason }}</p>
        @endif
    </div>
    <div class="flex items-center gap-2">
        @if($project->is_current)
            @if($project->status === 'under_review')
                @can('projects_under_review.approve')
                <form action="{{ route('project-reviews.approve', $project) }}" method="POST">
                    @csrf
                    <button type="submit" class="btn-primary">
                        <i class="fa-solid fa-check"></i>
                        {{ __('tenders.project_approve') }}
                    </button>
                </form>
                @endcan
                @can('projects_under_review.reject')
                <form action="{{ route('project-reviews.reject', $project) }}" method="POST"
                      @submit="if (! confirm('{{ __('tenders.project_reject_confirm') }}')) $event.preventDefault()">
                    @csrf
                    <button type="submit" class="btn-danger">
                        <i class="fa-solid fa-xmark"></i>
                        {{ __('tenders.project_reject') }}
                    </button>
                </form>
                @endcan
            @endif
            @if($canEditProject)
            <a href="{{ route('projects.edit', $project) }}" class="btn-secondary">
                <i class="fa-solid fa-pen"></i>
                {{ __('app.edit') }}
            </a>
            @endif
        @else
            <a href="{{ route('projects.show', $project->root_id) }}" class="btn-secondary">
                {{ __('tenders.project_view_current_version') }}
            </a>
        @endif
        @include('components.back-link', ['url' => $backUrl])
    </div>
</div>

<div class="card px-6 py-5 mb-5">
    <dl class="grid grid-cols-1 sm:grid-cols-3 gap-4 text-sm">
        <div>
            <dt class="text-slate-400 font-medium mb-0.5">{{ __('tenders.project_customer') }}</dt>
            <dd class="font-bold text-slate-800">{{ $project->customer?->localized_name ?? '—' }}</dd>
        </div>
        <div>
            <dt class="text-slate-400 font-medium mb-0.5">{{ __('tenders.project_tender') }}</dt>
            <dd class="font-bold text-slate-800">
                @if($project->tender)
                    <a href="{{ route('tenders.show', $project->tender) }}" class="text-indigo-600 hover:underline">{{ $project->tender->number }}</a>
                @else
                    —
                @endif
            </dd>
        </div>
        <div>
            <dt class="text-slate-400 font-medium mb-0.5">{{ __('tenders.project_created_by') }}</dt>
            <dd class="font-bold text-slate-800">{{ $project->creator?->name ?? '—' }}</dd>
        </div>
        @foreach(['execution_start_date', 'execution_end_date'] as $dateField)
        <div><dt class="text-slate-400 font-medium mb-0.5">{{ __('projects.'.$dateField) }}</dt><dd>{{ $project->{$dateField}?->format('Y-m-d') ?? '—' }}</dd></div>
        @endforeach
        @if($project->notes)
        <div class="sm:col-span-3">
            <dt class="text-slate-400 font-medium mb-0.5">{{ __('tenders.tender_notes') }}</dt>
            <dd class="text-slate-700">{{ $project->notes }}</dd>
        </div>
        @endif
    </dl>
</div>

<div class="card mb-5">
    <div class="card-header">
        <h3 class="font-bold text-slate-700 flex items-center gap-2">
            <i class="fa-solid fa-chart-pie text-emerald-500 text-sm"></i>
            {{ __('tenders.financial_analysis_section') }}
        </h3>
    </div>
    <div class="px-6 py-5 grid grid-cols-1 sm:grid-cols-3 gap-4">
        <div class="bg-slate-50 rounded-xl px-4 py-3">
            <p class="text-xs text-slate-400 font-medium mb-1">{{ __('tenders.financial_project_value') }}</p>
            <p class="text-xl font-black text-slate-800" dir="ltr">{{ number_format($financialSummary['value'], 3) }}</p>
        </div>
        <div class="bg-emerald-50 rounded-xl px-4 py-3">
            <p class="text-xs text-emerald-600 font-medium mb-1">{{ __('tenders.financial_paid') }}</p>
            <p class="text-xl font-black text-emerald-700" dir="ltr">{{ number_format($financialSummary['paid'], 3) }}</p>
        </div>
        <div class="bg-rose-50 rounded-xl px-4 py-3">
            <p class="text-xs text-rose-600 font-medium mb-1">{{ __('tenders.financial_due') }}</p>
            <p class="text-xl font-black text-rose-700" dir="ltr">{{ number_format($financialSummary['due'], 3) }}</p>
        </div>
    </div>
</div>

<div class="card mb-5">
    <div class="card-header">
        <h3 class="font-bold text-slate-700 flex items-center gap-2">
            <i class="fa-solid fa-users text-indigo-500 text-sm"></i>
            {{ __('tenders.project_team_section') }}
        </h3>
    </div>
    <div class="px-6 py-5">
        @php
            $canAssignTeam = $project->is_current && auth()->id() === $project->manager_id;
            $canAssignManager = $project->is_current && (auth()->user()->can('projects.edit') || auth()->user()->can('tenders.projects.edit'));
        @endphp
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 mb-4 text-sm">
            <div>
                <dt class="text-slate-400 font-medium mb-0.5">{{ __('tenders.project_manager') }}</dt>
                <dd class="font-bold text-slate-800">{{ $project->manager?->name ?? '—' }}</dd>
            </div>
            <div>
                <dt class="text-slate-400 font-medium mb-0.5">{{ __('tenders.project_engineer') }}</dt>
                <dd class="font-bold text-slate-800">{{ $project->engineer?->name ?? '—' }}</dd>
            </div>
            <div>
                <dt class="text-slate-400 font-medium mb-0.5">{{ __('tenders.project_foreman') }}</dt>
                <dd class="font-bold text-slate-800">{{ $project->foreman?->name ?? '—' }}</dd>
            </div>
        </div>
        @if($canAssignManager)
        <form action="{{ route('projects.assign-manager', $project) }}" method="POST" class="flex items-end gap-3 flex-wrap pt-4 border-t border-slate-100">
            @csrf
            <div class="flex-1 min-w-48">
                <label class="form-label">{{ __('tenders.project_manager') }}</label>
                <select name="manager_id" class="js-select2 form-select">
                    <option value="">{{ __('app.select') }}</option>
                    @foreach($employees as $employee)
                        <option value="{{ $employee->id }}" @selected($project->manager_id == $employee->id)>{{ $employee->name }}</option>
                    @endforeach
                </select>
            </div>
            <button type="submit" class="btn-primary btn-sm">
                <i class="fa-solid fa-floppy-disk"></i>
                {{ __('app.save') }}
            </button>
        </form>
        @endif
        @if($canAssignTeam)
        <form action="{{ route('projects.assign-team', $project) }}" method="POST" class="flex items-end gap-3 flex-wrap pt-4 border-t border-slate-100">
            @csrf
            <div class="flex-1 min-w-48">
                <label class="form-label">{{ __('tenders.project_engineer') }}</label>
                <select name="engineer_id" class="js-select2 form-select">
                    <option value="">{{ __('app.select') }}</option>
                    @foreach($employees as $employee)
                        <option value="{{ $employee->id }}" @selected($project->engineer_id == $employee->id)>{{ $employee->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="flex-1 min-w-48">
                <label class="form-label">{{ __('tenders.project_foreman') }}</label>
                <select name="foreman_id" class="js-select2 form-select">
                    <option value="">{{ __('app.select') }}</option>
                    @foreach($employees as $employee)
                        <option value="{{ $employee->id }}" @selected($project->foreman_id == $employee->id)>{{ $employee->name }}</option>
                    @endforeach
                </select>
            </div>
            <button type="submit" class="btn-primary btn-sm">
                <i class="fa-solid fa-floppy-disk"></i>
                {{ __('app.save') }}
            </button>
        </form>
        @endif
    </div>
</div>

@if($project->analyses->isNotEmpty())
<div class="card overflow-hidden mb-5">
    <div class="card-header">
        <h3 class="font-bold text-slate-700">{{ __('tenders.project_linked_analyses_section') }}</h3>
    </div>
    <div class="overflow-x-auto">
        <table class="w-full">
            <thead class="bg-slate-50 border-b border-slate-100">
                <tr>
                    <th class="px-5 py-3 text-start text-xs font-black text-slate-500 uppercase tracking-wider">{{ __('tenders.analysis_number') }}</th>
                    <th class="px-5 py-3 text-start text-xs font-black text-slate-500 uppercase tracking-wider">{{ __('tenders.analysis_branch') }}</th>
                    <th class="px-5 py-3 text-start text-xs font-black text-slate-500 uppercase tracking-wider">{{ __('app.created_at') }}</th>
                    <th class="px-5 py-3 w-20"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @foreach($project->analyses as $linkedAnalysis)
                <tr class="hover:bg-slate-50/50">
                    <td class="px-5 py-3 font-mono font-bold text-indigo-600">
                        <a href="{{ route('price-analyses.show', $linkedAnalysis) }}" class="hover:underline">{{ $linkedAnalysis->number }}</a>
                    </td>
                    <td class="px-5 py-3 text-sm text-slate-600">{{ $linkedAnalysis->branch?->localized_name }}</td>
                    <td class="px-5 py-3 text-sm text-slate-600" dir="ltr">{{ $linkedAnalysis->created_at->format('Y-m-d') }}</td>
                    <td class="px-5 py-3 text-end">
                        <a href="{{ route('price-analyses.show', $linkedAnalysis) }}" class="btn-secondary btn-sm">
                            <i class="fa-solid fa-eye"></i> {{ __('app.view') }}
                        </a>
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
@endif

<div class="card overflow-hidden mb-5">
    <div class="card-header">
        <h3 class="font-bold text-slate-700">{{ __('tenders.project_quote_items_section') }}</h3>
    </div>
    @if($quoteItems->isEmpty())
        <p class="px-6 py-6 text-sm text-slate-400">{{ __('tenders.no_project_quote_items') }}</p>
    @else
        <div class="overflow-x-auto">
            <table class="w-full">
                <thead class="bg-slate-50 border-b border-slate-100">
                    <tr>
                        <th class="px-5 py-3 text-start text-xs font-black text-slate-500 uppercase tracking-wider">{{ __('tenders.quote_item_quote_number') }}</th>
                        <th class="px-5 py-3 text-start text-xs font-black text-slate-500 uppercase tracking-wider">{{ __('tenders.quote_item_material') }}</th>
                        <th class="px-5 py-3 text-start text-xs font-black text-slate-500 uppercase tracking-wider">{{ __('tenders.quote_item_quantity') }}</th>
                        <th class="px-5 py-3 text-start text-xs font-black text-slate-500 uppercase tracking-wider">{{ __('tenders.quote_item_unit_price') }}</th>
                        <th class="px-5 py-3 text-start text-xs font-black text-slate-500 uppercase tracking-wider">{{ __('tenders.quote_item_assigned_to') }}</th>
                        <th class="px-5 py-3 w-56"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach($quoteItems as $item)
                    @php $assignment = $item->assignments->firstWhere('project_id', $project->id); @endphp
                    <tr class="transition-colors {{ $assignment && ! $assignment->is_done ? 'bg-amber-50 hover:bg-amber-100' : ($assignment?->is_done ? 'bg-emerald-50 hover:bg-emerald-100' : 'hover:bg-slate-50/50') }}">
                        <td class="px-5 py-3 font-mono text-xs text-slate-500">
                            {{ $item->quoteNumber }}
                            @if($item->voStatus === 'pending')
                                <span class="badge bg-amber-100 text-amber-700">{{ __('tenders.quote_pending_vo_badge') }}</span>
                            @else
                                {{-- Baseline item (not a still-pending VO) — tag it with the
                                     project's own CURRENT revision, so items from before/after a
                                     later-approved VO stay distinguishable at a glance. --}}
                                <span class="badge bg-slate-100 text-slate-500">{{ $project->revision_label }}</span>
                            @endif
                        </td>
                        <td class="px-5 py-3 text-sm font-bold text-slate-800">{{ $item->material?->localized_name ?? '—' }}</td>
                        <td class="px-5 py-3 text-sm text-slate-600" dir="ltr">{{ number_format($item->quantity, 3) }}</td>
                        <td class="px-5 py-3 text-sm text-slate-600" dir="ltr">{{ number_format($item->unit_price, 3) }}</td>
                        <td class="px-5 py-3 text-sm">
                            @if($assignment)
                                <span class="font-bold text-slate-700">{{ $assignment->assignee?->name }}</span>
                                @if($assignment->is_done)
                                    <span class="badge bg-emerald-100 text-emerald-700 ms-1">{{ __('tenders.quote_item_done') }}</span>
                                @endif
                                <div x-data="{ open: false }" class="mt-1">
                                    <button type="button" @click="open = true" class="text-xs text-indigo-600 hover:underline">
                                        <i class="fa-solid fa-comment-dots"></i>
                                        {{ __('tenders.view_comments') }} ({{ $assignment->comments->count() }})
                                    </button>
                                    <div x-show="open" x-cloak class="fixed inset-0 z-[9998] flex items-center justify-center bg-slate-900/40 backdrop-blur-sm p-4">
                                        <div @click.outside="open = false" class="bg-white rounded-2xl shadow-2xl w-full max-w-lg max-h-[85vh] flex flex-col">
                                            <div class="px-6 py-5 border-b border-slate-100 flex items-center justify-between">
                                                <h3 class="font-bold text-slate-800">{{ __('tenders.quote_item_comments_section') }}</h3>
                                                <button type="button" @click="open = false" class="p-1.5 text-slate-400 hover:text-rose-600 hover:bg-rose-50 rounded-lg transition-all">
                                                    <i class="fa-solid fa-xmark"></i>
                                                </button>
                                            </div>
                                            <div class="px-6 py-4 overflow-y-auto flex-1 space-y-3">
                                                @forelse($assignment->comments as $comment)
                                                    <div class="bg-slate-50 rounded-xl px-4 py-2.5">
                                                        <div class="flex items-center justify-between gap-2">
                                                            <span class="font-bold text-slate-800 text-sm">{{ $comment->user?->name }}</span>
                                                            <span class="text-xs text-slate-400" dir="ltr">{{ $comment->created_at->format('Y-m-d H:i') }}</span>
                                                        </div>
                                                        <p class="text-sm text-slate-700 mt-1">{{ $comment->body }}</p>
                                                    </div>
                                                @empty
                                                    <p class="text-sm text-slate-400 text-center py-6">{{ __('tenders.no_comments') }}</p>
                                                @endforelse
                                            </div>
                                            @if($project->is_current && ($canEditProject || auth()->id() === $assignment->assigned_to))
                                            <div class="px-6 py-4 border-t border-slate-100">
                                                <form action="{{ route('projects.item-assignments.comments.store', [$project, $assignment]) }}" method="POST" class="flex items-end gap-2">
                                                    @csrf
                                                    <textarea name="body" rows="2" required placeholder="{{ __('tenders.comment_placeholder') }}" class="form-input flex-1"></textarea>
                                                    <button type="submit" class="btn-primary btn-sm">{{ __('tenders.add_comment') }}</button>
                                                </form>
                                            </div>
                                            @endif
                                        </div>
                                    </div>
                                </div>
                            @else
                                <span class="text-slate-400">{{ __('tenders.quote_item_unassigned') }}</span>
                            @endif
                        </td>
                        <td class="px-5 py-3">
                            <div class="flex items-center justify-end gap-2">
                                @if($project->is_current)
                                    @if(! $assignment?->is_done && $canEditProject)
                                        <form action="{{ route('projects.item-assignments.store', $project) }}" method="POST" class="flex items-center gap-1.5">
                                            @csrf
                                            <input type="hidden" name="price_quote_item_id" value="{{ $item->id }}">
                                            <select name="assigned_to" class="js-select2 form-select" style="min-width:140px">
                                                @foreach($employees as $employee)
                                                    <option value="{{ $employee->id }}" @selected($assignment?->assigned_to == $employee->id)>{{ $employee->name }}</option>
                                                @endforeach
                                            </select>
                                            <button type="submit" class="btn-secondary btn-sm">{{ __('tenders.quote_item_assign') }}</button>
                                        </form>
                                    @endif
                                    @if($assignment && ! $assignment->is_done && ($canEditProject || auth()->id() === $assignment->assigned_to))
                                        <form action="{{ route('projects.item-assignments.mark-done', [$project, $assignment]) }}" method="POST">
                                            @csrf
                                            <button type="submit" class="btn-primary btn-sm">{{ __('tenders.quote_item_mark_done') }}</button>
                                        </form>
                                    @endif
                                @endif
                            </div>
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>

<div class="card overflow-hidden mb-5">
    <div class="card-header">
        <h3 class="font-bold text-slate-700">{{ __('tenders.project_devices_section') }}</h3>
    </div>
    @if($project->devices->isEmpty())
        <p class="px-6 py-6 text-sm text-slate-400">{{ __('tenders.no_devices') }}</p>
    @else
        <div class="overflow-x-auto">
            <table class="w-full">
                <thead class="bg-slate-50 border-b border-slate-100">
                    <tr>
                        <th class="px-5 py-3 text-start text-xs font-black text-slate-500 uppercase tracking-wider">{{ __('tenders.quote_item_material') }}</th>
                        <th class="px-5 py-3 text-start text-xs font-black text-slate-500 uppercase tracking-wider">{{ __('tenders.device_supply_date') }}</th>
                        <th class="px-5 py-3 text-start text-xs font-black text-slate-500 uppercase tracking-wider">{{ __('tenders.device_installation_date') }}</th>
                        <th class="px-5 py-3 text-start text-xs font-black text-slate-500 uppercase tracking-wider">{{ __('tenders.device_warranty_start_date') }}</th>
                        <th class="px-5 py-3 w-20"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach($project->devices as $device)
                    <tr class="hover:bg-slate-50/50" x-data="{ editing: false }">
                        <td class="px-5 py-3 text-sm font-bold text-slate-800">{{ $device->item?->material?->localized_name ?? '—' }}</td>
                        <td class="px-5 py-3 text-sm text-slate-600" dir="ltr" x-show="!editing">{{ $device->supply_date?->format('Y-m-d') ?? '—' }}</td>
                        <td class="px-5 py-3 text-sm text-slate-600" dir="ltr" x-show="!editing">{{ $device->installation_date?->format('Y-m-d') ?? '—' }}</td>
                        <td class="px-5 py-3 text-sm text-slate-600" dir="ltr" x-show="!editing">{{ $device->warranty_start_date?->format('Y-m-d') ?? '—' }}</td>
                        @if($project->is_current && $canEditProject)
                        <template x-if="editing">
                            <td colspan="4" class="px-5 py-3">
                                <form action="{{ route('projects.devices.store', $project) }}" method="POST" class="flex items-end gap-2 flex-wrap">
                                    @csrf
                                    <input type="hidden" name="price_quote_item_id" value="{{ $device->price_quote_item_id }}">
                                    <div>
                                        <label class="form-label">{{ __('tenders.device_supply_date') }}</label>
                                        <input type="date" name="supply_date" value="{{ $device->supply_date?->format('Y-m-d') }}" class="form-input">
                                    </div>
                                    <div>
                                        <label class="form-label">{{ __('tenders.device_installation_date') }}</label>
                                        <input type="date" name="installation_date" value="{{ $device->installation_date?->format('Y-m-d') }}" class="form-input">
                                    </div>
                                    <div>
                                        <label class="form-label">{{ __('tenders.device_warranty_start_date') }}</label>
                                        <input type="date" name="warranty_start_date" value="{{ $device->warranty_start_date?->format('Y-m-d') }}" class="form-input">
                                    </div>
                                    <button type="submit" class="btn-primary btn-sm">{{ __('app.save') }}</button>
                                    <button type="button" @click="editing = false" class="btn-secondary btn-sm">{{ __('app.cancel') }}</button>
                                </form>
                            </td>
                        </template>
                        @endif
                        <td class="px-5 py-3 text-end" x-show="!editing">
                            @if($project->is_current && $canEditProject)
                                <div class="flex items-center justify-end gap-1.5">
                                    <button type="button" @click="editing = true" class="p-1.5 text-slate-400 hover:text-amber-600 hover:bg-amber-50 rounded-lg transition-all">
                                        <i class="fa-solid fa-pen text-sm"></i>
                                    </button>
                                    <form action="{{ route('projects.devices.destroy', [$project, $device]) }}" method="POST">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="p-1.5 text-slate-400 hover:text-rose-600 hover:bg-rose-50 rounded-lg transition-all">
                                            <i class="fa-solid fa-trash text-sm"></i>
                                        </button>
                                    </form>
                                </div>
                            @endif
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
    @if($project->is_current && $canEditProject)
        @php $undevicedItems = $quoteItems->whereNotIn('id', $project->devices->pluck('price_quote_item_id')); @endphp
        @if($undevicedItems->isNotEmpty())
            <form action="{{ route('projects.devices.store', $project) }}" method="POST" class="px-6 py-4 border-t border-slate-100 flex items-end gap-2 flex-wrap">
                @csrf
                <div>
                    <label class="form-label">{{ __('tenders.quote_item_material') }}</label>
                    <select name="price_quote_item_id" class="js-select2 form-select" style="min-width:220px" required>
                        @foreach($undevicedItems as $item)
                            <option value="{{ $item->id }}">{{ $item->material?->localized_name ?? '—' }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="form-label">{{ __('tenders.device_supply_date') }}</label>
                    <input type="date" name="supply_date" class="form-input">
                </div>
                <div>
                    <label class="form-label">{{ __('tenders.device_installation_date') }}</label>
                    <input type="date" name="installation_date" class="form-input">
                </div>
                <div>
                    <label class="form-label">{{ __('tenders.device_warranty_start_date') }}</label>
                    <input type="date" name="warranty_start_date" class="form-input">
                </div>
                <button type="submit" class="btn-primary btn-sm">{{ __('tenders.add_device') }}</button>
            </form>
        @endif
    @endif
</div>

<div class="card overflow-hidden mb-5">
    <div class="card-header">
        <h3 class="font-bold text-slate-700">{{ __('tenders.project_questions_section') }}</h3>
    </div>
    <div class="px-6 py-5">
        @forelse($project->questions as $question)
            <div class="py-3 border-b border-slate-100 last:border-0">
                <div class="flex items-start justify-between gap-3 flex-wrap">
                    <div>
                        <p class="text-sm text-slate-800">{{ $question->question }}</p>
                        <p class="text-xs text-slate-400 mt-0.5">
                            {{ __('tenders.question_target_employee') }}: <span class="font-bold">{{ $question->askedTo?->name ?? __('app.all') }}</span>
                            · {{ $question->askedBy?->name }}
                        </p>
                    </div>
                </div>
                @if($question->answer)
                    <div class="mt-2 bg-emerald-50 rounded-lg px-3 py-2">
                        <p class="text-xs text-emerald-600 font-bold mb-0.5">{{ __('tenders.question_answer') }}</p>
                        <p class="text-sm text-slate-700">{{ $question->answer }}</p>
                    </div>
                @elseif($project->is_current && ($canEditProject || auth()->id() === $question->asked_to))
                    <form action="{{ route('projects.questions.answer', [$project, $question]) }}" method="POST" class="mt-2 flex items-end gap-2 flex-wrap">
                        @csrf
                        <div class="flex-1 min-w-48">
                            <input type="text" name="answer" class="form-input" placeholder="{{ __('tenders.question_answer') }}" required>
                        </div>
                        <button type="submit" class="btn-secondary btn-sm">{{ __('tenders.answer_question') }}</button>
                    </form>
                @endif
            </div>
        @empty
            <p class="text-sm text-slate-400 mb-4">{{ __('tenders.no_questions') }}</p>
        @endforelse

        @if($project->is_current && $canEditProject)
        <form action="{{ route('projects.questions.store', $project) }}" method="POST" class="mt-4 pt-4 border-t border-slate-100 flex items-end gap-3 flex-wrap">
            @csrf
            <div class="flex-1 min-w-56">
                <label class="form-label">{{ __('tenders.add_question') }}</label>
                <input type="text" name="question" class="form-input" required>
            </div>
            <div class="flex-1 min-w-40">
                <label class="form-label">{{ __('tenders.question_target_employee') }}</label>
                <select name="asked_to" class="js-select2 form-select">
                    <option value="">{{ __('app.all') }}</option>
                    @foreach($employees as $employee)
                        <option value="{{ $employee->id }}">{{ $employee->name }}</option>
                    @endforeach
                </select>
            </div>
            <button type="submit" class="btn-primary btn-sm">
                <i class="fa-solid fa-plus"></i>
                {{ __('tenders.add_question') }}
            </button>
        </form>
        @endif
    </div>
</div>

<div class="card overflow-hidden mb-5">
    <div class="card-header flex items-center justify-between">
        <h3 class="font-bold text-slate-700">{{ __('tenders.project_agreements_section') }}</h3>
        @if($project->is_current)
            @can('agreements.create')
            <a href="{{ route('agreements.create', ['project_id' => $project->id]) }}" class="btn-secondary btn-sm">
                <i class="fa-solid fa-plus"></i>
                {{ __('tenders.add_project_agreement') }}
            </a>
            @endcan
        @endif
    </div>
    <div class="px-6 py-5">
        @forelse($project->agreements as $agreement)
            <div class="flex items-center justify-between py-2 border-b border-slate-100 last:border-0">
                <a href="{{ $agreement->url }}" target="_blank" rel="noopener" class="text-indigo-600 hover:underline text-sm flex items-center gap-2">
                    <i class="fa-solid fa-file-contract"></i>
                    {{ $agreement->number }}
                </a>
                <span class="text-xs text-slate-400">{{ $agreement->created_at->format('Y-m-d') }}</span>
            </div>
        @empty
            <p class="text-sm text-slate-400">{{ __('tenders.no_project_agreements') }}</p>
        @endforelse
    </div>
</div>



<div class="card overflow-hidden mt-5">
    <div class="card-header">
        <h3 class="font-bold text-slate-700">{{ __('tenders.project_attachments') }}</h3>
    </div>
    <div class="px-6 py-5">
        @forelse($project->attachments as $attachment)
            <div class="flex items-center justify-between py-2 border-b border-slate-100 last:border-0">
                <a href="{{ $attachment->url }}" target="_blank" rel="noopener" class="text-indigo-600 hover:underline text-sm flex items-center gap-2">
                    <i class="fa-solid fa-paperclip"></i>
                    {{ $attachment->name }}
                </a>
                @if($project->is_current && $canEditProject)
                <form action="{{ route('projects.attachments.destroy', [$project, $attachment]) }}" method="POST">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="p-1.5 text-slate-400 hover:text-rose-600 hover:bg-rose-50 rounded-lg transition-all">
                        <i class="fa-solid fa-trash text-sm"></i>
                    </button>
                </form>
                @endif
            </div>
        @empty
            <p class="text-sm text-slate-400 mb-4">{{ __('tenders.no_project_attachments') }}</p>
        @endforelse

        @if($project->is_current && $canEditProject)
        <form action="{{ route('projects.attachments.store', $project) }}" method="POST" enctype="multipart/form-data"
              class="mt-4 pt-4 border-t border-slate-100 space-y-3"
              x-data="{
                nextId: 1,
                rows: [{ id: 0 }],
                addRow() { this.rows.push({ id: this.nextId++ }); },
                removeRow(id) { if (this.rows.length > 1) this.rows = this.rows.filter(r => r.id !== id); },
              }">
            @csrf
            <template x-for="row in rows" :key="row.id">
                <div class="flex items-end gap-3 flex-wrap">
                    <div class="flex-1 min-w-40">
                        <label class="form-label">{{ __('tenders.project_attachment_name') }}</label>
                        <input type="text" :name="`attachments[${row.id}][name]`" class="form-input">
                    </div>
                    <div class="flex-1 min-w-56">
                        <label class="form-label">{{ __('tenders.project_attachment_file') }}</label>
                        <input type="file" :name="`attachments[${row.id}][file]`" class="form-input">
                    </div>
                    <button type="button" @click="removeRow(row.id)"
                            class="p-2.5 text-slate-400 hover:text-rose-600 hover:bg-rose-50 rounded-lg transition-all flex-shrink-0">
                        <i class="fa-solid fa-trash text-sm"></i>
                    </button>
                </div>
            </template>
            <div class="flex items-center gap-3">
                <button type="button" @click="addRow()" class="btn-secondary btn-sm">
                    <i class="fa-solid fa-plus"></i>
                    {{ __('tenders.project_attachment_add_row') }}
                </button>
                <button type="submit" class="btn-primary btn-sm">
                    <i class="fa-solid fa-upload"></i>
                    {{ __('tenders.project_attachment_upload') }}
                </button>
            </div>
        </form>
        @endif
    </div>
</div>

@if($project->is_current && $project->versions->isNotEmpty())
<div class="card overflow-hidden mt-5">
    <div class="card-header">
        <h3 class="font-bold text-slate-700">{{ __('tenders.project_version_history') }}</h3>
    </div>
    <div class="px-6 py-4">
        @foreach($project->versions as $oldVersion)
            <div class="flex items-center justify-between py-2 border-b border-slate-100 last:border-0">
                <span class="text-sm text-slate-600">
                    <span class="font-mono font-bold" dir="ltr">{{ $oldVersion->number }}</span>
                    — <span dir="ltr">{{ $oldVersion->updated_at->format('Y-m-d H:i') }}</span>
                </span>
                <a href="{{ route('projects.show', $oldVersion) }}" class="btn-secondary btn-sm">
                    <i class="fa-solid fa-eye"></i> {{ __('app.view') }}
                </a>
            </div>
        @endforeach
    </div>
</div>
@endif
@endsection
