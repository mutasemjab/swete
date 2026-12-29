@if($entry?->attachment_path)
    <a href="{{ $entry->attachment_url }}" target="_blank" rel="noopener" class="block text-sm font-bold text-indigo-600 hover:underline">
        <i class="fa-solid fa-paperclip"></i> {{ $entry->attachment_name }}
    </a>
@endif
