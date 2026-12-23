@extends('layouts.app')
@section('title', __('superheat.title'))
@section('breadcrumb', __('superheat.title'))
@section('content')
<div class="page-header"><div><h1 class="page-title">{{ __('superheat.title') }}</h1><p class="page-subtitle">{{ __('superheat.subtitle') }}</p></div></div>
<div class="card px-6 py-5 mb-5"><p class="font-bold">{{ __('superheat.formula') }}</p><p class="text-sm text-slate-500 mt-2">{{ __('superheat.dew_note') }}</p></div>
<form method="GET" action="{{ route('superheat-calculator.index') }}" class="card px-6 py-5 mb-5 grid grid-cols-1 sm:grid-cols-3 gap-4">
    @if($unit)<input type="hidden" name="equipment_unit_id" value="{{ $unit->id }}">@endif
    <div><label for="refrigerant" class="form-label">{{ __('equipment.superheat_refrigerant') }}</label><select id="refrigerant" name="refrigerant" class="form-select" required>@foreach($refrigerants as $refrigerant)<option @selected(\App\Support\Superheat::normalizeRefrigerant(request('refrigerant', 'R-410A')) === $refrigerant)>{{ $refrigerant }}</option>@endforeach</select></div>
    <div><label for="suction-temp" class="form-label">{{ __('superheat.temperature') }}</label><div class="flex gap-2"><input id="suction-temp" name="suction_temp_c" type="number" step="any" value="{{ request('suction_temp_c') }}" class="form-input" required><select name="temp_unit" class="form-select w-24" aria-label="{{ __('superheat.temperature') }}">@foreach(['C','F','K'] as $tu)<option @selected(request('temp_unit', 'C') === $tu)>{{ $tu }}</option>@endforeach</select></div></div>
    <div><label for="suction-pressure" class="form-label">{{ __('equipment.superheat_suction_pressure') }}</label><div class="flex gap-2"><input id="suction-pressure" name="suction_pressure" type="number" step="any" value="{{ request('suction_pressure') }}" class="form-input" required><select name="pressure_unit" class="form-select w-24" aria-label="{{ __('equipment.superheat_suction_pressure') }}">@foreach(['bar','psi','kpa','mpa'] as $pu)<option value="{{ $pu }}" @selected(request('pressure_unit', 'bar') === $pu)>{{ $pu }}</option>@endforeach</select></div></div>
    <div><label for="pressure-reference" class="form-label">{{ __('superheat.pressure_reference') }}</label><select id="pressure-reference" name="pressure_reference" class="form-select">@foreach(['gauge','absolute'] as $reference)<option value="{{ $reference }}" @selected(request('pressure_reference', 'gauge') === $reference)>{{ __('superheat.'.$reference) }}</option>@endforeach</select></div>
    <div><label for="atmosphere" class="form-label">{{ __('superheat.atmosphere') }}</label><input id="atmosphere" name="atmosphere_bar" type="number" step="any" min="0.001" max="2" value="{{ request('atmosphere_bar', '1.01325') }}" required class="form-input"></div>
    <div class="flex items-end"><button class="btn-primary w-full">{{ __('equipment.superheat_calculate') }}</button></div>
    @if($errors->any())<div class="sm:col-span-3 form-error">{{ $errors->first() }}</div>@endif
</form>
@if($result)
    <section class="card px-6 py-8 mb-5 text-center" id="superheat-result" aria-live="polite">
        @if($result['message'])<p class="text-amber-800 font-bold">{{ $result['message'] }}</p>
        @else
            <p class="text-5xl font-black text-teal-700" dir="ltr">{{ $result['superheat'] }} K</p>
            <p class="mt-3">{{ __('equipment.superheat_saturation_temp') }}: <bdi>{{ $result['saturation_temp'] }} °C</bdi></p>
            @if($result['zone'])<p class="mt-2">{{ __('equipment.superheat_zone_'.$result['zone']) }} (<bdi>{{ $band[0] }}–{{ $band[1] }} K</bdi>)</p>@endif
            @if($result['superheat'] < 0)<p class="text-amber-800 mt-3">{{ __('superheat.negative_note') }}</p>@endif
        @endif
    </section>
@endif
<div class="card px-6 py-5 text-sm text-slate-500 space-y-2"><p>{{ __('superheat.reference_note') }}</p><p>{{ __('superheat.limits_note') }}</p><p><a href="https://coolprop.org/coolprop/HighLevelAPI.html" target="_blank" rel="noopener" class="underline">{{ __('superheat.source') }}</a></p></div>
@endsection
