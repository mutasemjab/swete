@if($entry)
    <span class="badge {{ ['approved' => 'bg-emerald-100 text-emerald-700', 'rejected' => 'bg-rose-100 text-rose-700', 'pending' => 'bg-amber-100 text-amber-700'][$entry->approval_status] }}">
        {{ __('x8.status_'.$entry->approval_status) }}
    </span>
    @if($entry->granted_discount_percent !== null)
        <p class="mt-1 text-xs text-slate-600">{{ __('x8.reject_new_discount_label') }} <bdi>{{ number_format($entry->granted_discount_percent, 2) }}%</bdi></p>
    @endif
@else
    <span class="text-xs text-slate-400">{{ __('x8.not_requested') }}</span>
@endif
