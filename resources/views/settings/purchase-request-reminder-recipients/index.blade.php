@extends('layouts.app')

@section('title', __('settings.purchase_request_reminder_recipients'))
@section('breadcrumb', __('settings.purchase_request_reminder_recipients'))

@section('content')
<div class="page-header">
    <div>
        <h1 class="page-title">{{ __('settings.purchase_request_reminder_recipients') }}</h1>
        <p class="page-subtitle">{{ __('material_orders.settings_hint') }}</p>
    </div>
</div>

<form action="{{ route('settings.purchase-request-reminder-recipients.update') }}" method="POST">
    @csrf
    @method('PUT')

    <div class="card mb-5">
        <div class="card-header">
            <h3 class="font-bold text-slate-700 flex items-center gap-2">
                <i class="fa-solid fa-bell text-indigo-500 text-sm"></i>
                {{ __('settings.purchase_request_reminder_recipients') }}
            </h3>
        </div>
        <div class="px-6 py-5">
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-5">
                @foreach(['internal', 'external'] as $channel)
                    <div>
                        <label class="form-label">{{ __('material_orders.'.$channel) }}</label>
                        <select name="{{ $channel }}" required class="js-select2 form-select">
                            <option value="">{{ __('app.select') }}</option>
                            @foreach($users as $user)
                                <option value="{{ $user->id }}" @selected(old($channel, $responsibles[$channel] ?? '') == $user->id)>{{ $user->name }} · {{ $user->email }}</option>
                            @endforeach
                        </select>
                        @error($channel)<p class="form-error">{{ $message }}</p>@enderror
                    </div>
                @endforeach
            </div>
        </div>
    </div>

    <div class="flex items-center gap-3">
        <button type="submit" class="btn-primary">
            <i class="fa-solid fa-floppy-disk"></i>
            {{ __('app.save') }}
        </button>
    </div>
</form>
@endsection
