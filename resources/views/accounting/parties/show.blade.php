@extends('layouts.app')

@php
    $isCustomer = $currentModule === 'customers';
    $resource = 'accounting.'.$currentModule;
    $groupUrl = $party->group
        ? route($isCustomer ? 'accounting.customer-groups.show' : 'accounting.supplier-groups.show', $party->group)
        : null;
    $backUrl = $groupUrl && request()->boolean('from_group')
        ? $groupUrl
        : route($resource.'.index', request()->only(['search', 'group_id', 'page']));
    $canEdit = auth()->user()->canAny(['clients.'.$currentModule.'.edit', $resource.'.edit']);
    $extraValues = $party->extraFieldValues
        ->filter(fn ($entry) => $entry->field?->status && (filled($entry->value) || $entry->file_path))
        ->sortBy('field.sort_order');
@endphp

@section('title', $party->localized_name)
@section('breadcrumb', __('accounting.'.$currentModule))

@section('content')
<div class="page-header flex-wrap gap-3">
    <div>
        <div class="flex flex-wrap items-center gap-3">
            <h1 class="page-title">{{ $party->localized_name }}</h1>
            @include('accounting.parties._status', ['active' => $party->status])
        </div>
        <p class="page-subtitle">
            <bdi class="font-mono">{{ $party->code }}</bdi>
            @if($groupUrl)
                · <a href="{{ $groupUrl }}" class="text-indigo-600 hover:underline">{{ $party->group->localized_name }}</a>
            @else
                · {{ __('accounting.without_group') }}
            @endif
        </p>
    </div>
    <div class="flex gap-2">
        <a href="{{ $backUrl }}" class="btn-secondary">
            <i class="fa-solid fa-arrow-left rtl:rotate-180"></i> {{ __('app.back_to_list') }}
        </a>
        @if($canEdit)
            <a href="{{ route($resource.'.edit', $party) }}" class="btn-primary">
                <i class="fa-solid fa-pen"></i> {{ __('app.edit') }}
            </a>
        @endif
    </div>
</div>

<section class="card mb-5">
    <h2 class="card-header font-bold text-slate-800">{{ __($isCustomer ? 'accounting.customer' : 'accounting.supplier') }}</h2>
    <dl class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-3 gap-5 px-6 py-5 text-sm text-slate-800">
        @foreach([
            'app.name' => $party->name,
            'app.name_en' => $party->name_en,
            'accounting.party_phone' => $party->phone,
            'accounting.party_email' => $party->email,
            'accounting.party_address' => $party->address,
            'accounting.party_tax_number' => $party->tax_number,
            'accounting.party_opening_balance' => $party->opening_balance,
            'accounting.party_created_by' => $party->creator?->name,
            'app.created_at' => $party->created_at?->toDateString(),
        ] as $label => $value)
            <div class="min-w-0">
                <dt class="text-xs font-semibold text-slate-500 mb-1">{{ __($label) }}</dt>
                <dd class="break-words"><bdi dir="{{ $label === 'accounting.party_phone' ? 'ltr' : 'auto' }}">{{ $value ?? '—' }}</bdi></dd>
            </div>
        @endforeach
        @if($isCustomer && $party->localized_shipping_address_lines)
            <div>
                <dt class="text-xs font-semibold text-slate-500 mb-1">{{ __('accounting.customer_default_shipping_address') }}</dt>
                <dd class="whitespace-pre-line">{{ implode("\n", $party->localized_shipping_address_lines) }}</dd>
            </div>
        @elseif(!$isCustomer && $party->location_scope)
            <div>
                <dt class="text-xs font-semibold text-slate-500 mb-1">{{ __('accounting.supplier_location_scope') }}</dt>
                <dd>
                    {{ __('tenders.location_'.$party->location_scope) }}
                    {{ $party->location_scope === 'inside_jordan' ? $party->governorate?->localized_name : $party->country?->localized_name }}
                </dd>
            </div>
        @endif
    </dl>
    @if($canEdit && ($party->commercial_registration_path || $party->personal_id_path))
        <div class="flex flex-wrap gap-2 px-6 pb-5">
            @foreach(['commercial_registration' => $party->commercial_registration_url, 'personal_id' => $party->personal_id_url] as $label => $url)
                @if($url)
                    <a class="btn-secondary btn-sm" href="{{ $url }}" target="_blank" rel="noopener">
                        <i class="fa-solid fa-paperclip"></i> {{ __('clients.'.$label) }}
                    </a>
                @endif
            @endforeach
        </div>
    @endif
</section>

<section class="card mb-5 overflow-hidden">
    <h2 class="card-header font-bold text-slate-800">{{ __('clients.contacts_section') }}</h2>
    @if($party->contacts->isEmpty())
        <p class="p-6 text-sm text-slate-500">{{ __('clients.no_contacts') }}</p>
    @else
        <div class="overflow-x-auto">
            <table class="w-full text-sm text-slate-700">
                <thead class="bg-slate-50 text-xs text-slate-500">
                    <tr>
                        @foreach(['contact_name', 'contact_job_title', 'contact_phone', 'contact_email'] as $label)
                            <th class="px-6 py-3 text-start">{{ __('clients.'.$label) }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach($party->contacts as $contact)
                        <tr>
                            <td class="px-6 py-4 font-bold">{{ $contact->name }}</td>
                            <td class="px-6 py-4">{{ $contact->job_title ?? '—' }}</td>
                            <td class="px-6 py-4"><bdi dir="ltr">{{ $contact->phone ?? '—' }}</bdi></td>
                            <td class="px-6 py-4"><bdi>{{ $contact->email ?? '—' }}</bdi></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</section>

@if(!$isCustomer && $party->shipping_instruction)
    <section class="card mb-5">
        <h2 class="card-header font-bold text-slate-800">{{ __('accounting.supplier_shipping_instruction') }}</h2>
        <div class="p-6 overflow-x-auto text-sm">{!! \Mews\Purifier\Facades\Purifier::clean($party->shipping_instruction, 'rich_text') !!}</div>
    </section>
@endif

@if($extraValues->isNotEmpty())
    <section class="card mb-5">
        <h2 class="card-header font-bold text-slate-800">{{ __('clients.extra_fields_section') }}</h2>
        <dl class="grid grid-cols-1 sm:grid-cols-2 gap-5 px-6 py-5 text-sm">
            @foreach($extraValues as $entry)
                <div class="min-w-0">
                    <dt class="text-xs font-semibold text-slate-500 mb-1">{{ $entry->field->localized_label }}</dt>
                    <dd class="break-words">
                        @if($entry->file_path)
                            <a href="{{ $entry->file_url }}" target="_blank" rel="noopener" class="text-indigo-600 hover:underline">{{ __('app.view') }}</a>
                        @else
                            <span class="whitespace-pre-line">{{ $entry->value }}</span>
                        @endif
                    </dd>
                </div>
            @endforeach
        </dl>
    </section>
@endif
@endsection
