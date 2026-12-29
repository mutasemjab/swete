@extends('layouts.app')
@section('title', __('analyses.notes'))
@section('breadcrumb', __('analyses.notes'))
@section('content')
<div class="page-header">
    <h1 class="page-title">{{ __('analyses.notes') }}</h1>
</div>
<div class="card divide-y divide-slate-100">
    @foreach($notes->prepend(null) as $note)
        @php
            $canSave = $note
                ? auth()->user()->canAny(['analyses.price_analyses.edit', 'tenders.price_analyses.edit'])
                : auth()->user()->canAny(['analyses.price_analyses.create', 'tenders.price_analyses.create']);
            $bag = $errors->getBag('note'.($note?->id ?? ''));
        @endphp
        @if(!$note && !$canSave) @continue @endif
        <form method="POST" class="p-5" action="{{ $note ? route('analysis-notes.update', $note) : route('analysis-notes.store') }}">
            @csrf
            @if($note) @method('PUT') @endif
            <fieldset class="flex flex-wrap items-end gap-4" @disabled(!$canSave)>
                <label class="w-40"><span class="form-label">{{ __('analyses.number') }}</span>
                    <input class="form-input" dir="ltr" name="number" required maxlength="40" value="{{ $bag->any() ? old('number') : $note?->number }}">
                </label>
                <label class="flex-1 min-w-48"><span class="form-label">{{ __('analyses.title') }}</span>
                    <input class="form-input" name="title" required maxlength="500" value="{{ $bag->any() ? old('title') : $note?->title }}">
                </label>
                <label class="flex items-center gap-2 py-2">
                    <input type="hidden" name="active" value="0">
                    <input type="checkbox" name="active" value="1" @checked($bag->any() ? old('active') : ($note?->active ?? true))>
                    {{ __('app.active') }}
                </label>
                @if($canSave)<button class="{{ $note ? 'btn-secondary' : 'btn-primary' }}">{{ $note ? __('app.save') : __('analyses.add_note') }}</button>@endif
            </fieldset>
            @foreach($bag->all() as $message)<p class="form-error">{{ $message }}</p>@endforeach
        </form>
    @endforeach
</div>
@endsection
