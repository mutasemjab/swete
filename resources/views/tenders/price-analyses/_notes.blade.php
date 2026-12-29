@foreach($line->analysis_notes ?? [] as $note)
    <p class="text-xs text-slate-500 mt-1"><bdi>{{ $note['number'] }}</bdi> · {{ $note['title'] }}</p>
@endforeach
