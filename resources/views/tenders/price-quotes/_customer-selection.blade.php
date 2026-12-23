<section class="card px-6 py-5 mb-5" id="customer-selection">
    <h2 class="font-bold text-slate-800">{{ __('quotations.customer_selection') }}</h2>
    <p class="text-sm text-slate-500 mt-2 mb-4">{{ __('quotations.selection_hint') }}</p>
    @foreach(['customerVersion' => 'prepared_version', 'acceptedVersion' => 'accepted_option'] as $relation => $label)
        @if($selectedVersion = $liveQuote->{$relation})
            <div class="flex flex-wrap items-center gap-3 mb-3 rounded-lg p-3 {{ $relation === 'acceptedVersion' ? 'bg-emerald-50 text-emerald-800' : 'bg-indigo-50 text-indigo-800' }}">
                <strong>{{ __('quotations.'.$label) }}: <bdi>{{ $selectedVersion->number }}</bdi></strong>
                <bdi>{{ number_format($selectedVersion->total, 3) }} {{ $selectedVersion->currency?->code }}</bdi>
                <a href="{{ route('price-quotes.show', $selectedVersion) }}" class="underline">{{ __('app.view') }}</a>
                <a href="{{ route('price-quotes.print', [$selectedVersion, 'lang' => 'ar']) }}" target="_blank" rel="noopener" class="btn-secondary btn-sm">{{ __('tenders.quote_print_ar') }}</a>
                <a href="{{ route('price-quotes.print', [$selectedVersion, 'lang' => 'en']) }}" target="_blank" rel="noopener" class="btn-secondary btn-sm">{{ __('tenders.quote_print_en') }}</a>
            </div>
        @endif
    @endforeach
    @canany(['quotations.price_quotes.edit', 'tenders.price_quotes.edit'])
        <form action="{{ route('price-quotes.customer-selection', $liveQuote) }}" method="POST" class="flex flex-wrap items-end gap-3">
            @csrf
            <div class="flex-1" style="min-width:220px">
                <label for="customer-version" class="form-label">{{ __('quotations.version') }}</label>
                <select id="customer-version" name="version_number" class="form-input">
                    @foreach(collect([$liveQuote])->concat($liveQuote->versions) as $version)
                        <option value="{{ $version->number }}" @selected(old('version_number', $liveQuote->customerVersion?->number ?? $priceQuote->number) === $version->number)>{{ $version->number }}{{ $version->is_current ? ' — '.__('quotations.current_version') : '' }}</option>
                    @endforeach
                </select>
            </div>
            <button name="selection" value="send" class="btn-primary">{{ __('quotations.select_to_send') }}</button>
            <button name="selection" value="accept" class="btn-secondary">{{ __('quotations.accept_option') }}</button>
            @if($liveQuote->accepted_version_id)<button name="selection" value="clear_accept" class="btn-secondary">{{ __('quotations.clear_accept') }}</button>@endif
        </form>
        @error('version_number')<p class="form-error">{{ $message }}</p>@enderror
    @endcanany
</section>
