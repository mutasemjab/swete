@extends('layouts.app')

@section('title', __('maintenance.edit_template'))
@section('breadcrumb', __('maintenance.edit_template'))

@php($backUrl = \App\Support\BackNavigation::url())

@section('content')
<div class="page-header">
    <div>
        <h1 class="page-title">{{ __('maintenance.edit_template') }}</h1>
        <p class="page-subtitle">{{ $template->localized_name }}</p>
    </div>
    @include('components.back-link', ['url' => $backUrl])
</div>

<div class="card px-5 py-4 mb-5 bg-amber-50 border-amber-100 flex items-start gap-3">
    <i class="fa-solid fa-circle-info text-amber-500 mt-0.5"></i>
    <p class="text-sm text-amber-800">{{ __('maintenance.edit_template_hint') }}</p>
</div>

<form action="{{ route('report-templates.update', $template) }}" method="POST">
    @csrf
    @method('PUT')
    @if($dynamicFormsReady && ($template->machine_type || request()->boolean('equipment_form') || old('form_mode') === 'equipment'))
        @include('maintenance.report-templates._equipment-form')
    @else
        @if($dynamicFormsReady)
        <p class="mb-4"><a class="btn-secondary" href="{{ route('report-templates.edit', [$template, 'equipment_form' => 1]) }}">{{ __('maintenance.equipment_form_convert') }}</a></p>
        @endif
        @include('maintenance.report-templates._form')
    @endif

    <div class="flex items-center gap-3">
        <button type="submit" class="btn-primary">
            <i class="fa-solid fa-floppy-disk"></i>
            {{ __('app.save') }}
        </button>
        <a href="{{ $backUrl }}" class="btn-secondary">{{ __('app.cancel') }}</a>
    </div>
</form>
@endsection
