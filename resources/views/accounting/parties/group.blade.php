@extends('layouts.app')

@php
    $groupResource = $currentModule === 'customers' ? 'customer-groups' : 'supplier-groups';
    $groupRoute = 'accounting.'.$groupResource;
@endphp

@section('title', $group->localized_name)
@section('breadcrumb', __('accounting.'.str_replace('-', '_', $groupResource)))

@section('content')
<div class="page-header flex-wrap gap-3">
    <div>
        <div class="flex items-center gap-3">
            <h1 class="page-title">{{ $group->localized_name }}</h1>
            @include('accounting.parties._status', ['active' => $group->status])
        </div>
        @if($group->parent)
            <p class="page-subtitle">
                {{ __('accounting.parent_group') }}
                <a class="text-indigo-600 hover:underline" href="{{ route($groupRoute.'.show', $group->parent) }}">{{ $group->parent->localized_name }}</a>
            </p>
        @endif
    </div>
    <a href="{{ route($groupRoute.'.index') }}" class="btn-secondary">
        <i class="fa-solid fa-arrow-left rtl:rotate-180"></i> {{ __('app.back_to_list') }}
    </a>
</div>

@if($group->children->isNotEmpty())
    <div class="card px-6 py-4 mb-5 flex items-center flex-wrap gap-3">
        <h2 class="text-sm font-bold text-slate-700">{{ __('accounting.subgroups') }}</h2>
        @foreach($group->children as $child)
            <a class="btn-secondary btn-sm" href="{{ route($groupRoute.'.show', $child) }}">
                <i class="fa-solid fa-folder text-indigo-500"></i> {{ $child->localized_name }}
            </a>
        @endforeach
    </div>
@endif

<section class="card overflow-hidden">
    <div class="card-header">
        <h2 class="font-bold text-slate-800">
            {{ __('accounting.'.$currentModule) }}
            <span class="badge bg-indigo-50 text-indigo-700">{{ $members->count() }}</span>
        </h2>
    </div>
    @if($members->isEmpty())
        <p class="py-16 text-center text-slate-500">{{ __('accounting.no_group_'.$currentModule) }}</p>
    @else
        <div class="overflow-x-auto">
            <table class="w-full text-sm text-slate-600">
                <thead class="bg-slate-50 text-xs text-slate-500">
                    <tr>
                        <th class="hidden sm:table-cell px-5 py-3 text-start">{{ __('accounting.party_code') }}</th>
                        <th class="px-5 py-3 text-start">{{ __('accounting.party_name') }}</th>
                        <th class="hidden md:table-cell px-5 py-3 text-start">{{ __('accounting.party_phone') }}</th>
                        <th class="hidden lg:table-cell px-5 py-3 text-start">{{ __('accounting.party_email') }}</th>
                        <th class="hidden sm:table-cell px-5 py-3 text-start">{{ __('app.status') }}</th>
                        <th class="px-5 py-3 text-end">{{ __('app.actions') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach($members as $member)
                        <tr class="hover:bg-slate-50">
                            <td class="hidden sm:table-cell px-5 py-4 font-mono whitespace-nowrap">{{ $member->code }}</td>
                            <td class="px-5 py-4">
                                <p class="font-bold text-slate-800">{{ $member->localized_name }}</p>
                                <div class="sm:hidden mt-1 text-xs text-slate-500">
                                    <bdi>{{ $member->code }}</bdi>
                                    @include('accounting.parties._status', ['active' => $member->status])
                                </div>
                            </td>
                            <td class="hidden md:table-cell px-5 py-4"><bdi dir="ltr">{{ $member->phone ?? '—' }}</bdi></td>
                            <td class="hidden lg:table-cell px-5 py-4"><bdi>{{ $member->email ?? '—' }}</bdi></td>
                            <td class="hidden sm:table-cell px-5 py-4">@include('accounting.parties._status', ['active' => $member->status])</td>
                            <td class="px-5 py-4 text-end">
                                <a class="btn-secondary btn-sm" href="{{ route('accounting.'.$currentModule.'.show', [$member, 'from_group' => 1]) }}">
                                    <i class="fa-solid fa-eye"></i> {{ __('app.view') }}
                                </a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</section>
@endsection
