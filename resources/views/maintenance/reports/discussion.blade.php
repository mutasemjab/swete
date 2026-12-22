@extends('layouts.app')
@section('title', $report->number)
@section('breadcrumb', __('maintenance.report_discussion'))
@section('content')
<div class="page-header">
    <div><h1 class="page-title">{{ $report->number }}</h1><p>{{ $report->customer?->localized_name }} · {{ $report->coverage_label }}</p></div>
    <a class="btn-secondary" href="{{ route('report-discussions.index') }}">{{ __('maintenance.report_discussions') }}</a>
</div>
@can('maintenance.view')<a class="btn-secondary mb-4" href="{{ route('maintenance-reports.show', $report) }}">{{ __('app.view') }}</a>@endcan
@include('maintenance.reports._comments')
@endsection
