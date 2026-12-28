@php
    $route = 'accounting.'.$resource;
    $permission = str_replace('-', '_', $resource);
    $filters = str_ends_with($resource, '-groups') ? [] : request()->only(['search', 'group_id', 'page']);
@endphp
<div class="flex items-center justify-end gap-1">
    <a href="{{ route($route.'.show', [$record] + $filters) }}" class="btn-secondary btn-sm whitespace-nowrap">
        <i class="fa-solid fa-eye text-indigo-600"></i> {{ __('app.view') }}
    </a>
    @canany(['clients.'.$permission.'.edit', 'accounting.'.$permission.'.edit'])
        <a href="{{ route($route.'.edit', $record) }}" title="{{ __('app.edit') }}"
           class="p-1.5 text-slate-400 hover:text-amber-600 hover:bg-amber-50 rounded-lg transition-all">
            <i class="fa-solid fa-pen text-sm"></i>
        </a>
    @endcanany
    @canany(['clients.'.$permission.'.delete', 'accounting.'.$permission.'.delete'])
        <button type="button" title="{{ __('app.delete') }}"
                @click="$dispatch('delete-confirm', { action: '{{ route($route.'.destroy', $record) }}', message: '{{ __('app.delete_confirm_msg') }}' })"
                class="p-1.5 text-slate-400 hover:text-rose-600 hover:bg-rose-50 rounded-lg transition-all">
            <i class="fa-solid fa-trash text-sm"></i>
        </button>
    @endcanany
</div>
