@extends('layouts.app')
@section('title', __('maintenance.report_discussions'))
@section('breadcrumb', __('maintenance.report_discussions'))
@section('content')
<div class="page-header">
    <h1 class="page-title">{{ __('maintenance.report_discussions') }}</h1>
    @can('maintenance.reports.create')<a class="btn-secondary" href="{{ route('maintenance-visits.mobile.create') }}">{{ __('maintenance.mobile_visit_title') }}</a>@endcan
</div>
@forelse($reports as $report)
<a class="card p-5 mb-3 block" href="{{ route('maintenance-reports.discussion', $report) }}">
    <strong>{{ $report->number }} — {{ $report->customer?->localized_name }}</strong>
    <p class="text-sm text-slate-500">{{ $report->date->format('Y-m-d') }} · {{ $report->coverage_label }} · {{ __('maintenance.comments_count', ['count' => $report->comments_count]) }}</p>
</a>
@empty
<p>{{ __('maintenance.no_reports') }}</p>
@endforelse
{{ $reports->links() }}
@endsection
