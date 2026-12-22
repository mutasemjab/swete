@if($report->canDiscuss(auth()->user()))
<section class="card p-5 mb-5" id="report-comments">
    <h2 class="font-bold text-lg mb-4">{{ __('maintenance.report_discussion') }}</h2>
    <p class="text-sm text-slate-500 mb-4">{{ __('maintenance.discussion_hint') }}</p>
    @forelse($report->comments as $comment)
        <article class="border-b border-slate-100 py-3">
            <div class="flex flex-wrap justify-between gap-2 text-sm">
                <strong>{{ $comment->user?->name ?? '—' }}</strong>
                <time dir="ltr" class="text-slate-500">{{ $comment->created_at->format('Y-m-d H:i') }}</time>
            </div>
            <p class="whitespace-pre-wrap break-words mt-2">{{ $comment->body }}</p>
        </article>
    @empty
        <p class="text-slate-500">{{ __('maintenance.no_comments') }}</p>
    @endforelse
    <form method="POST" action="{{ route('maintenance-reports.comments.store', $report) }}" class="mt-5">
        @csrf
        <label for="comment-body-{{ $report->id }}" class="form-label">{{ __('maintenance.add_comment') }}</label>
        <textarea id="comment-body-{{ $report->id }}" name="body" rows="3" maxlength="5000" required class="form-input">{{ old('body') }}</textarea>
        @error('body')<p class="form-error">{{ $message }}</p>@enderror
        <button type="submit" class="btn-primary mt-3">{{ __('maintenance.add_comment') }}</button>
    </form>
</section>
@endif
