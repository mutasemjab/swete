<section class="card px-6 py-5 mb-5">
    <h3 class="font-bold text-slate-700 mb-3">{{ __('superheat.reading_units') }}</h3>
    <div class="grid grid-cols-1 sm:grid-cols-4 gap-4">
        <div><label class="form-label" for="report-temp-unit">{{ __('superheat.temperature_unit') }}</label><select id="report-temp-unit" name="reading_units[temp_unit]" class="form-select">@foreach(['C','F','K'] as $value)<option @selected(old('reading_units.temp_unit', 'C') === $value)>{{ $value }}</option>@endforeach</select></div>
        <div><label class="form-label" for="report-pressure-unit">{{ __('superheat.pressure_unit') }}</label><select id="report-pressure-unit" name="reading_units[pressure_unit]" class="form-select">@foreach(['bar','psi','kpa','mpa'] as $value)<option @selected(old('reading_units.pressure_unit', 'bar') === $value)>{{ $value }}</option>@endforeach</select></div>
        <div><label class="form-label" for="report-pressure-reference">{{ __('superheat.pressure_reference') }}</label><select id="report-pressure-reference" name="reading_units[pressure_reference]" class="form-select">@foreach(['gauge','absolute'] as $value)<option value="{{ $value }}" @selected(old('reading_units.pressure_reference', 'gauge') === $value)>{{ __('superheat.'.$value) }}</option>@endforeach</select></div>
        <div><label class="form-label" for="report-atmosphere">{{ __('superheat.atmosphere') }}</label><input id="report-atmosphere" name="reading_units[atmosphere_bar]" class="form-input" type="number" step="any" min="0.001" max="2" value="{{ old('reading_units.atmosphere_bar', '1.01325') }}" required></div>
    </div>
    <p class="text-xs text-slate-500 mt-3">{{ __('superheat.reference_note') }}</p>
    @foreach(['temp_unit','pressure_unit','pressure_reference','atmosphere_bar'] as $key)@error('reading_units.'.$key)<p class="form-error">{{ $message }}</p>@enderror @endforeach
</section>
