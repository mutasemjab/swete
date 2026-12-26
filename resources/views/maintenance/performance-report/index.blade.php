@extends('layouts.app')

@section('title', __('maintenance.performance_report_title'))
@section('breadcrumb', __('maintenance.performance_report_title'))

@section('content')
<div class="page-header">
    <div>
        <h1 class="page-title">{{ __('maintenance.performance_report_title') }}</h1>
        <p class="page-subtitle">{{ __('maintenance.performance_report_subtitle') }}</p>
    </div>
</div>

<div class="card mb-5 px-5 py-4">
    <form method="GET" class="flex items-end flex-wrap gap-3">
        <div>
            <label class="form-label">{{ __('maintenance.performance_from') }}</label>
            <input type="date" name="from" value="{{ request('from', $from->format('Y-m-d')) }}" class="form-input" dir="ltr">
        </div>
        <div>
            <label class="form-label">{{ __('maintenance.performance_to') }}</label>
            <input type="date" name="to" value="{{ request('to', $to->format('Y-m-d')) }}" class="form-input" dir="ltr">
        </div>
        <button type="submit" class="btn-primary">{{ __('maintenance.performance_filter') }}</button>
    </form>
</div>

<div class="card overflow-hidden">
    @if($rows->isEmpty())
        <div class="flex flex-col items-center justify-center py-20 text-center">
            <div class="w-20 h-20 bg-slate-100 rounded-3xl flex items-center justify-center mb-5">
                <i class="fa-solid fa-chart-column text-slate-400 text-3xl"></i>
            </div>
            <p class="text-slate-800 font-bold text-lg">{{ __('maintenance.performance_no_activity') }}</p>
        </div>
    @else
        <div class="overflow-x-auto">
            <table class="w-full">
                <thead class="bg-slate-50 border-b border-slate-100">
                    <tr>
                        <th class="px-5 py-3.5 text-start text-xs font-black text-slate-500 uppercase tracking-wider">{{ __('maintenance.performance_technician') }}</th>
                        <th class="px-5 py-3.5 text-start text-xs font-black text-slate-500 uppercase tracking-wider">{{ __('maintenance.performance_customers_visited') }}</th>
                        <th class="px-5 py-3.5 text-start text-xs font-black text-slate-500 uppercase tracking-wider">{{ __('maintenance.performance_visits_count') }}</th>
                        <th class="px-5 py-3.5 text-start text-xs font-black text-slate-500 uppercase tracking-wider">{{ __('maintenance.performance_reports_count') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach($rows as $row)
                    <tr class="hover:bg-slate-50/50 transition-colors">
                        <td class="px-5 py-4 font-bold text-slate-800">{{ $row['technician']?->name ?? '—' }}</td>
                        <td class="px-5 py-4 text-sm text-slate-600">{{ $row['customers_visited'] }}</td>
                        <td class="px-5 py-4 text-sm text-slate-600">{{ $row['visits_count'] }}</td>
                        <td class="px-5 py-4 text-sm text-slate-600">{{ $row['reports_count'] }}</td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
@endsection
