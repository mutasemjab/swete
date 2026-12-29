<div>
    <label class="form-label">{{ __('material_orders.channel') }}</label>
    <select name="channel" required class="form-select">
        @foreach(['internal', 'external'] as $channel)
            <option value="{{ $channel }}" @selected(old('channel', $defaultChannel ?? 'internal') === $channel)>{{ __('material_orders.'.$channel) }}</option>
        @endforeach
    </select>
    @error('channel')<p class="form-error">{{ $message }}</p>@enderror
</div>
