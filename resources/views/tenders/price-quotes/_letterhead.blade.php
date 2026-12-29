<div class="logos" aria-hidden="true">
    @foreach($doc->logos as $logo)
        <img src="{{ \App\Support\QuoteDocument::imageUrl($logo['path']) }}" alt="" @class(['template' => $logo['default']])
             style="left:{{ $logo['x'] }}pt;top:{{ $logo['y'] }}pt;width:{{ $logo['width'] }}pt;height:{{ $logo['height'] }}pt">
    @endforeach
</div>
