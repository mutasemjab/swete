@extends('layouts.app')

@section('title', __('tenders.edit_price_analysis'))
@section('breadcrumb', __('tenders.edit_price_analysis'))

@section('content')
<div class="page-header">
    <div>
        <h1 class="page-title">{{ __('tenders.edit_price_analysis') }}</h1>
        <p class="page-subtitle">{{ $analysis->number }}</p>
    </div>
    @include('components.back-link', ['url' => $backUrl])
</div>

<form action="{{ route('price-analyses.update', $analysis) }}" method="POST">
    @csrf
    @method('PUT')
    <input type="hidden" name="back" value="{{ $backUrl }}">
    @include('tenders.price-analyses._form', ['analysis' => $analysis, 'branches' => $branches, 'currencies' => $currencies, 'ciatDiscounts' => $ciatDiscounts, 'materialCategories' => $materialCategories, 'units' => $units])

    <div class="flex items-center gap-3">
        <button type="submit" class="btn-primary">
            <i class="fa-solid fa-floppy-disk"></i>
            {{ __('app.save') }}
        </button>
        <a href="{{ $backUrl }}" class="btn-secondary">{{ __('app.cancel') }}</a>
    </div>
</form>
@endsection
