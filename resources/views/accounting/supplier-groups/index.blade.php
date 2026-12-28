@extends('layouts.app')

@section('title', __('accounting.supplier_groups'))
@section('breadcrumb', __('accounting.supplier_groups'))

@section('content')
<div class="page-header flex-wrap gap-3">
    <div>
        <h1 class="page-title">{{ __('accounting.supplier_groups') }}</h1>
        <p class="page-subtitle">{{ __('accounting.group_name') }}</p>
    </div>
    <a href="{{ route('accounting.supplier-groups.create') }}" class="btn-primary">
        <i class="fa-solid fa-plus"></i>
        {{ __('accounting.add_group_supplier') }}
    </a>
</div>

<div class="grid grid-cols-2 lg:grid-cols-3 gap-4 mb-6">
    <div class="card px-5 py-4 flex items-center gap-4">
        <div class="w-11 h-11 rounded-xl bg-blue-100 flex items-center justify-center flex-shrink-0">
            <i class="fa-solid fa-sitemap text-blue-600"></i>
        </div>
        <div>
            <p class="text-2xl font-black text-slate-800">{{ $groups->count() }}</p>
            <p class="text-xs text-slate-500 font-medium mt-0.5">{{ __('accounting.total_groups') }}</p>
        </div>
    </div>
</div>

<div class="card overflow-hidden">
    @if($groups->isEmpty())
        <div class="flex flex-col items-center justify-center py-20 text-center">
            <div class="w-20 h-20 bg-slate-100 rounded-3xl flex items-center justify-center mb-5">
                <i class="fa-solid fa-sitemap text-slate-400 text-3xl"></i>
            </div>
            <p class="text-slate-800 font-bold text-lg">{{ __('accounting.no_groups') }}</p>
            <a href="{{ route('accounting.supplier-groups.create') }}" class="btn-primary mt-5">
                <i class="fa-solid fa-plus"></i>
                {{ __('accounting.add_first_group') }}
            </a>
        </div>
    @else
        <div class="overflow-x-auto">
            <table class="w-full">
                <thead class="bg-slate-50 border-b border-slate-100">
                    <tr>
                        <th class="px-5 py-3.5 text-start text-xs font-black text-slate-500 uppercase tracking-wider">{{ __('accounting.group_name') }}</th>
                        <th class="px-5 py-3.5 text-start text-xs font-black text-slate-500 uppercase tracking-wider hidden sm:table-cell">{{ __('accounting.parent_group') }}</th>
                        <th class="px-5 py-3.5 text-start text-xs font-black text-slate-500 uppercase tracking-wider hidden sm:table-cell">{{ __('accounting.suppliers') }}</th>
                        <th class="px-5 py-3.5 text-start text-xs font-black text-slate-500 uppercase tracking-wider hidden sm:table-cell">{{ __('app.status') }}</th>
                        <th class="px-5 py-3.5 text-end text-xs font-black text-slate-500 uppercase tracking-wider">{{ __('app.actions') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach($groups as $group)
                    <tr class="hover:bg-slate-50/50 transition-colors">
                        <td class="px-3 sm:px-5 py-4">
                            <p class="font-bold text-slate-800 break-words">{{ $group->localized_name }}</p>
                            <div class="sm:hidden mt-1 text-xs text-slate-500">
                                {{ __('accounting.suppliers') }} ({{ $group->suppliers_count }})
                                @include('accounting.parties._status', ['active' => $group->status])
                            </div>
                        </td>
                        <td class="hidden sm:table-cell px-5 py-4 text-sm text-slate-500">{{ $group->parent?->localized_name ?? '—' }}</td>
                        <td class="hidden sm:table-cell px-5 py-4 text-sm font-bold text-slate-700">{{ $group->suppliers_count }}</td>
                        <td class="hidden sm:table-cell px-5 py-4">
                            @include('accounting.parties._status', ['active' => $group->status])
                        </td>
                        <td class="px-3 sm:px-5 py-4">
                            @include('accounting.parties._actions', ['resource' => 'supplier-groups', 'record' => $group])
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
@endsection
