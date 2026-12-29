@extends('layouts.app')

@php $hasSelection = $analysis->items->contains(fn ($line) => $line->x8 !== null); @endphp
@section('title', __($hasSelection ? 'tenders.x8_edit' : 'x8.create') . ' — ' . $analysis->number)
@section('breadcrumb', $analysis->number)

@section('content')
<div class="page-header">
    <div>
        <h1 class="page-title">{{ __($hasSelection ? 'tenders.x8_edit' : 'x8.create') }}</h1>
        <p class="page-subtitle">{{ $analysis->number }} — {{ $analysis->branch?->localized_name }}</p>
    </div>
    <div class="flex items-center gap-2">
        <a href="{{ route('price-analyses.x8.show', $analysis) }}" class="btn-secondary">
            <i class="fa-solid fa-arrow-right-to-bracket fa-flip-horizontal"></i>
            {{ __('app.cancel') }}
        </a>
    </div>
</div>

@if(session('success'))
    <div class="alert-success mb-5">{{ session('success') }}</div>
@endif

<form action="{{ route('price-analyses.x8.save', $analysis) }}" method="POST" enctype="multipart/form-data">
    @csrf
    <input type="hidden" name="version" value="{{ $hasSelection ? $analysis->x8->version : 0 }}">
    <input type="hidden" name="analysis_version" value="{{ $analysis->version }}">
    <p class="mb-3 text-sm font-bold">{{ __('x8.select') }}</p>
    @foreach($errors->all() as $message)<p class="form-error mb-2">{{ $message }}</p>@endforeach

    <div class="card overflow-hidden mb-5">
        <div class="overflow-x-auto">
            <table class="w-full">
                <thead class="bg-slate-50 border-b border-slate-100">
                    <tr>
                        <th class="px-5 py-3 text-start text-xs font-black text-slate-500 uppercase tracking-wider">{{ __('tenders.analysis_item_model') }}</th>
                        <th class="px-5 py-3 text-start text-xs font-black text-slate-500 uppercase tracking-wider w-28">{{ __('tenders.analysis_item_quantity') }}</th>
                        <th class="px-5 py-3 text-start text-xs font-black text-slate-500 uppercase tracking-wider w-32">L.P</th>
                        <th class="px-5 py-3 text-start text-xs font-black text-slate-500 uppercase tracking-wider w-36">{{ __('tenders.analysis_item_required_discount') }}</th>
                        <th class="px-5 py-3 text-start text-xs font-black text-slate-500 uppercase tracking-wider">{{ __('app.notes') }}</th>
                        <th class="px-5 py-3 text-start text-xs font-black text-slate-500">{{ __('x8.attachment') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach($analysis->items as $item)
                    @php $index = $item->id; $checked = old('version') !== null ? old('x8.'.$index.'.price_analysis_item_id') : $item->x8; @endphp
                    @php $existingNotes = old('x8.'.$index.'.notes', $item->x8?->notes ?: ['']); @endphp
                    <tr class="hover:bg-slate-50/50 transition-colors" x-data="{ selected: {{ $checked ? 'true' : 'false' }}, notes: {{ json_encode($existingNotes) }} }">
                        <td class="px-5 py-3">
                            <input type="checkbox" class="me-2" aria-label="{{ __('x8.select') }}" x-model="selected" @checked($checked)>
                            <input type="hidden" :disabled="!selected" name="x8[{{ $index }}][price_analysis_item_id]" value="{{ $item->id }}">
                            <span class="font-bold text-slate-800">{{ $item->material?->localized_name ?: '—' }}</span>
                            @if($item->ciat_model)
                            <span class="text-slate-400 text-sm ms-1" dir="ltr">({{ $item->ciat_model }})</span>
                            @endif
                            @include('tenders.price-analyses._notes', ['line' => $item])
                            @include('x8._status', ['entry' => $item->x8])
                        </td>
                        <td class="px-5 py-3 text-slate-600" dir="ltr">
                            {{ number_format((float) $item->quantity, 3) }}
                        </td>
                        <td class="px-5 py-3 text-slate-600" dir="ltr">
                            {{ number_format((float) $item->list_price, 3) }}
                        </td>
                        <td class="px-5 py-3">
                            <div class="relative">
                                <input type="number"
                                       :disabled="!selected" required name="x8[{{ $index }}][required_discount_percent]"
                                       value="{{ old('x8.'.$index.'.required_discount_percent', $item->x8?->required_discount_percent) }}"
                                       step="0.01" min="0" max="100" dir="ltr"
                                       class="form-input !pe-6 @error('x8.'.$index.'.required_discount_percent') is-invalid @enderror">
                                <span class="absolute top-1/2 -translate-y-1/2 end-2 text-slate-400 text-xs pointer-events-none">%</span>
                            </div>
                            @error('x8.'.$index.'.required_discount_percent')
                                <p class="form-error"><i class="fa-solid fa-circle-exclamation"></i>{{ $message }}</p>
                            @enderror
                        </td>
                        <td class="px-5 py-3">
                            <div class="space-y-1">
                                <template x-for="(note, nIndex) in notes" :key="nIndex">
                                    <div class="flex items-center gap-1">
                                        <input type="text" :disabled="!selected" :name="`x8[{{ $index }}][notes][${nIndex}]`" x-model="notes[nIndex]"
                                               class="form-input !py-1 !text-xs" placeholder="{{ __('tenders.quote_item_note_placeholder') }}">
                                        <button type="button" @click="notes.splice(nIndex, 1)"
                                                class="p-1 text-slate-300 hover:text-rose-600 flex-shrink-0">
                                            <i class="fa-solid fa-xmark text-xs"></i>
                                        </button>
                                    </div>
                                </template>
                                <button type="button" :disabled="!selected" @click="notes.push('')"
                                        class="text-xs font-semibold text-indigo-600 hover:underline">
                                    <i class="fa-solid fa-plus"></i> {{ __('tenders.quote_add_item_note') }}
                                </button>
                            </div>
                        </td>
                        <td class="px-5 py-3" style="min-width:15rem">
                            @include('x8._attachment', ['entry' => $item->x8])
                            <input type="text" :disabled="!selected" name="x8[{{ $index }}][attachment_name]" maxlength="200"
                                   value="{{ old('x8.'.$index.'.attachment_name', $item->x8?->attachment_name) }}"
                                   placeholder="{{ __('x8.attachment_name') }}" class="form-input !text-xs">
                            <input type="file" :disabled="!selected" name="x8[{{ $index }}][file]" class="mt-2 text-xs w-full"
                                   accept=".pdf,.jpg,.jpeg,.png,.doc,.docx,.xls,.xlsx,.zip">
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    <div class="flex justify-end gap-2 mb-5">
        <a href="{{ route('price-analyses.x8.show', $analysis) }}" class="btn-secondary">
            {{ __('app.cancel') }}
        </a>
        <button type="submit" class="btn-primary">
            <i class="fa-solid fa-floppy-disk"></i>
            {{ __('app.save') }}
        </button>
    </div>
</form>
@endsection
