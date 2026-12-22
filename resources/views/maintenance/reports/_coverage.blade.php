<div>
    <label class="form-label" for="coverage_type">{{ __('maintenance.coverage_type') }}</label>
    <select id="coverage_type" name="coverage_type" class="form-select">
        <option value="">{{ __(!empty($inheritCoverage) ? 'maintenance.coverage_auto' : 'maintenance.coverage_unknown') }}</option>
        @foreach(\App\Models\EquipmentUnit::COVERAGE_TYPES as $coverage)
            <option value="{{ $coverage }}" @selected(old('coverage_type', $coverageValue ?? null) === $coverage)>{{ __('maintenance.coverage_'.$coverage) }}</option>
        @endforeach
    </select>
    @error('coverage_type')<p class="form-error">{{ $message }}</p>@enderror
</div>
