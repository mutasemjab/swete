<form method="GET" action="{{ $indexUrl }}" class="card px-5 py-4 mb-4 flex flex-wrap items-end gap-3">
    <div class="flex-1 min-w-52">
        <label for="party-search" class="form-label">{{ __('app.search') }}</label>
        <input type="search" id="party-search" name="search" value="{{ request('search') }}" maxlength="255"
               placeholder="{{ __('accounting.party_search_hint') }}" class="form-input">
    </div>
    <div class="w-full sm:w-64">
        <label for="party-group" class="form-label">{{ __('accounting.group_name') }}</label>
        <select id="party-group" name="group_id" class="form-select js-select2">
            <option value="">{{ __('accounting.all_groups') }}</option>
            <option value="none" @selected(request('group_id') === 'none')>{{ __('accounting.without_group') }}</option>
            @foreach($groups as $group)
                <option value="{{ $group->id }}" @selected(request('group_id') == $group->id)>
                    {{ $group->parent ? $group->parent->localized_name.' / ' : '' }}{{ $group->localized_name }}
                </option>
            @endforeach
        </select>
    </div>
    <button type="submit" class="btn-primary">
        <i class="fa-solid fa-magnifying-glass"></i> {{ __('app.search') }}
    </button>
    @if(request()->anyFilled(['search', 'group_id']))
        <a href="{{ $indexUrl }}" class="btn-secondary">
            <i class="fa-solid fa-xmark"></i> {{ __('app.clear_filters') }}
        </a>
    @endif
</form>
