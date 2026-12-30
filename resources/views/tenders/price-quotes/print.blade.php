@php
    $rtl = app()->isLocale('ar');
    $contacts = $doc->contacts;
@endphp
<!doctype html>
<html lang="{{ app()->getLocale() }}" dir="{{ $rtl ? 'rtl' : 'ltr' }}">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $priceQuote->number }} · {{ $doc->project }}</title>
<style>
    @page { size: A4; margin: 0; }
    * { box-sizing: border-box; }
    body { margin: 0; background: #e9edf2; color: black; font: 10pt/1.15 Arial, sans-serif; }
    p, h1, h2 { margin: 0; }
    .toolbar { display: flex; align-items: center; justify-content: space-between; gap: 10px; flex-wrap: wrap;
        max-width: 210mm; margin: 16px auto; padding: 0 16px; font: 14px/1.5 'Segoe UI', Arial, sans-serif; }
    .toolbar a, .toolbar button { color: #173951; font: inherit; font-weight: bold; }
    .toolbar button { border: 0; border-radius: 8px; background: #173951; color: white; padding: 9px 20px; cursor: pointer; }
    .toolbar [role=status] { flex-basis: 100%; color: #7c4108; background: #fff4d0; padding: 8px 12px; }
    .sheet { position: relative; margin: 0 auto 18px; width: 210mm; min-height: 297mm; background: white;
        box-shadow: 0 8px 35px #17395118; overflow-wrap: anywhere; }
    .sheet::before { content: ''; position: absolute; inset: 24pt; border: .5pt solid #000; pointer-events: none; }
    .logos { position: absolute; inset: 0 0 auto; height: 110pt; direction: ltr; }
    .logos img { position: absolute; object-fit: contain; }
    .logos img.template { object-fit: fill; }
    .cover { text-align: center; font: 700 22pt/27pt 'Times New Roman', serif; break-after: page; }
    .cover-content { padding: 220pt 60pt 0; }
    .cover h1, .cover h2 { font: inherit; }
    .cover h2 { margin-top: 81pt; }
    .project, .company { text-decoration: underline; text-underline-offset: 2pt; }
    .contact { position: absolute; inset: auto 35pt 127pt; font: 11pt/13.5pt 'Times New Roman', serif; }
    .contact p:first-child { font-size: 12pt; line-height: 14.5pt; }
    .contact a { color: #0563c1; }
    .flow { width: 100%; border-spacing: 0; table-layout: fixed; }
    .flow > thead > tr > td { height: 114pt; }
    .flow > tfoot > tr > td { height: 36pt; }
    .flow > tbody > tr > td { padding: 0 29pt; }
    td { padding: 0; }
    .letter, .terms, .closing { margin-inline: 43pt; }
    .reference { padding-inline-end: 3pt; text-align: end; font-size: 12pt; line-height: 14pt; }
    .subject { margin-top: 9pt; font-size: 12pt; line-height: 14pt; }
    .proposal { margin-top: 14pt; line-height: 11.6pt; }
    .items { width: 100%; margin-top: 40pt; table-layout: fixed; border-collapse: collapse; text-align: center;
        font: 11pt/1.2 Calibri, Arial, sans-serif; }
    .items th, .items td { border: .75pt solid black; padding: 2pt 3pt; vertical-align: middle; }
    .items th { background: #d9dada; height: 41pt; padding-block: 0; }
    html[lang=en] .items th:nth-child(2) { padding-inline: 8pt; }
    .items tr, .totals, .closing, .terms li { break-inside: avoid; }
    .items .line td { min-height: 37pt; height: 37pt; }
    .item-name { display: block; font: bold 10pt/12pt Calibri, Arial, sans-serif; }
    .item-notes-label { font: bold 9pt/11pt Calibri, Arial, sans-serif; margin-top: 2pt; }
    .item-notes { font: bold 9pt/11pt Calibri, Arial, sans-serif; white-space: pre-line; }
    .original-price { font-size: 9pt; }
    .totals td { height: 22pt; font-weight: bold; }
    .grand td:first-child { font-size: 14pt; }
    .terms { margin-top: 27pt; font-size: 9pt; font-weight: bold; line-height: 12.8pt; }
    .terms h2 { font: inherit; text-decoration: underline; break-after: avoid; }
    .terms ul { margin: 7pt 0 0; padding-inline-start: 18pt; }
    .terms li { padding-inline-start: 0; }
    .closing { margin-top: 20pt; font-size: 12pt; line-height: 15pt; }
    .closing p { margin-bottom: 8pt; }
    .closing p:first-child { font-size: 10pt; line-height: 12pt; }
    .phone { padding-inline-start: 37pt; }
    .stamp { display: block; width: 130pt; height: auto; margin: 21pt 0 12pt; margin-inline-start: 102pt; transform: rotate(-9deg); }
    .signature { display: block; height: 34pt; width: auto; margin: 4pt 0; }
    [dir=rtl] .items { font-family: Arial, sans-serif; }
    [dir=rtl] .proposal { line-height: 14pt; }
    @media print {
        body { background: white; print-color-adjust: exact; -webkit-print-color-adjust: exact; }
        .toolbar, .details .logos, .details::before { display: none; }
        .sheet { width: 100%; margin: 0; box-shadow: none; min-height: 0; background: transparent; }
        .cover { height: 296.8mm; }
        .cover::before, .cover .logos { position: fixed; z-index: 1; }
        .flow > thead, .items thead { display: table-header-group; break-inside: avoid; }
        .flow > tfoot { display: table-footer-group; break-inside: avoid; }
    }
</style>
</head>
<body>
<nav class="toolbar">
    <span>{{ __('quotations.print_hint') }} · <bdi>{{ $priceQuote->number }}</bdi></span>
    <a href="{{ route('price-quotes.word', ['priceQuote' => $priceQuote, 'lang' => app()->getLocale()]) }}">{{ __('quotations.word') }}</a>
    <button type="button" onclick="window.print()">{{ __('external_purchases.print') }} / PDF</button>
    @if($doc->phone === '')<p role="status">{{ __('quotations.phone_missing') }}</p>@endif
</nav>
<main>
    <section class="sheet cover">
        @include('tenders.price-quotes._letterhead')
        <div class="cover-content">
            <h1>{{ __('quotations.prepared_by') }}:</h1>
            <p class="company">{{ __('quotations.cover_company') }}</p>
            <h2>{{ __('quotations.project_title') }}:</h2>
            <p class="project"><bdi>{{ $doc->project }}</bdi></p>
        </div>
        <div class="contact">
            <p>{{ $contacts['city'] }}</p>
            <p>{{ __('quotations.tel') }}: <bdi dir="ltr">{{ $contacts['phone'] }}</bdi> &nbsp; {{ __('quotations.fax') }}: <bdi dir="ltr">{{ $contacts['fax'] }}</bdi></p>
            <p>{{ $contacts['box'] }}</p>
            <p>{{ __('quotations.email') }}: <a dir="ltr" href="mailto:{{ $contacts['email'] }}">{{ $contacts['email'] }}</a></p>
        </div>
    </section>
    <section class="sheet details">
        @include('tenders.price-quotes._letterhead')
        {{-- Repeated spacers leave the frame and letterhead clear on continuation pages. --}}
        <table role="presentation" class="flow">
            <thead aria-hidden="true"><tr><td></td></tr></thead>
            <tbody><tr><td>
                <div class="letter">
                    <div class="reference">
                        <p>{{ __('quotations.doc_date') }}{{ $rtl ? ':' : ':-' }} <bdi dir="ltr">{{ $priceQuote->date->format('d/m/Y') }}</bdi></p>
                        <p>{{ __('quotations.doc_reference') }}{{ $rtl ? ':' : ':-' }} <bdi dir="ltr">{{ $doc->reference }}</bdi></p>
                    </div>
                    <h2 class="subject">{{ __('quotations.subject_project') }}: <bdi>{{ $doc->project }}</bdi></h2>
                    <p class="proposal">{{ __('quotations.proposal', ['company' => $doc->company]) }}</p>
                </div>
                <table class="items">
                    <colgroup><col style="width:68%"><col style="width:10.4%"><col style="width:9.3%"><col style="width:12.3%"></colgroup>
                    <thead><tr>
                        <th>{{ __('quotations.unit_reference') }}</th>
                        <th>{{ __('quotations.unit_price') }}<br><bdi>({{ $doc->currency }})</bdi></th>
                        <th>{{ __('quotations.quantity') }}</th>
                        <th>{{ __('quotations.total_price') }}<br><bdi>({{ $doc->currency }})</bdi></th>
                    </tr></thead>
                    <tbody>
                        @foreach($doc->rows as $row)
                            <tr class="line">
                                <td>
                                    <span class="item-name">@foreach($row['lines'] as $line)@unless($loop->first)<br>@endunless<bdi>{{ $line }}</bdi>@endforeach</span>
                                    @if($row['notes'])
                                        <p class="item-notes-label">{{ __('quotations.with_following_options') }}:</p>
                                        <div class="item-notes">@foreach($row['notes'] as $note)<p><bdi>{{ $note }}</bdi></p>@endforeach</div>
                                    @endif
                                    @if($row['original'])<p class="original-price">{{ $row['original'] }}</p>@endif
                                </td>
                                <td><bdi dir="ltr">{{ $row['price'] }}</bdi></td>
                                <td><bdi dir="ltr">{{ $row['quantity'] }}</bdi></td>
                                <td><bdi dir="ltr">{{ $row['total'] }}</bdi></td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tbody class="totals">
                        @foreach($doc->totals as [$label, $value])
                            <tr @class(['grand' => $loop->last])><td colspan="3">{{ $label }}</td><td><bdi dir="ltr">{{ $value }}</bdi></td></tr>
                        @endforeach
                    </tbody>
                </table>
                <section class="terms">
                    <h2>{{ __('quotations.important_notes') }}:</h2>
                    <ul>@foreach($doc->notes as $line)<li><bdi>{{ $line }}</bdi></li>@endforeach</ul>
                </section>
                <div class="closing">
                    <p>{{ __('quotations.regards') }}</p>
                    @if($doc->signature)<img class="signature" src="{{ \App\Support\QuoteDocument::imageUrl($doc->signature) }}" alt="">@endif
                    @if($doc->author !== '')<p><bdi>{{ $doc->author }}</bdi></p>@endif
                    <p>{{ mb_strtoupper($doc->company) }}</p>
                    @if($doc->phone !== '')<p class="phone"><bdi dir="ltr">{{ $doc->phone }}</bdi></p>@endif
                    <img class="stamp" src="{{ \App\Support\QuoteDocument::imageUrl(\App\Support\QuoteDocument::STAMP) }}" alt="{{ $doc->company }}">
                </div>
            </td></tr></tbody>
            <tfoot aria-hidden="true"><tr><td></td></tr></tfoot>
        </table>
    </section>
</main>
</body>
</html>
