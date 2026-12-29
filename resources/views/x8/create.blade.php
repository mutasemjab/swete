@extends('layouts.app')
@section('title', __('x8.create'))
@section('breadcrumb', __('x8.create'))
@section('content')
<div class="page-header">
    <h1 class="page-title">{{ __('x8.create') }}</h1>
    <a href="{{ route('x8.index') }}" class="btn-secondary">{{ __('app.cancel') }}</a>
</div>
<div class="card p-6" x-data="{ url: '' }">
    <label class="form-label">{{ __('tenders.analysis_number') }}</label>
    <select class="js-select2 form-select" x-model="url">
        <option value="">{{ __('app.select') }}</option>
        @foreach($analyses as $analysis)
            <option value="{{ route('price-analyses.x8.edit', $analysis) }}">{{ $analysis->number }} · {{ $analysis->linked?->number }} {{ $analysis->linked?->localized_title }}</option>
        @endforeach
    </select>
    <button type="button" :disabled="!url" @click="window.location.assign(url)" class="btn-primary mt-4">{{ __('x8.select') }}</button>
</div>
@endsection
