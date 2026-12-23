<!doctype html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->isLocale('ar') ? 'rtl' : 'ltr' }}">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $priceQuote->number }} · {{ $priceQuote->customer?->localized_name }}</title>
<style>
    @page { size: A4; margin: 13mm 12mm 15mm; }
    * { box-sizing: border-box; }
    body { margin: 0; background: #e9edf2; color: #243548; font: 12px/1.65 'Segoe UI', Tahoma, Arial, sans-serif; }
    .toolbar { max-width: 210mm; margin: 24px auto 14px; display: flex; align-items: center; justify-content: space-between; gap: 16px; padding: 0 18px; }
    .toolbar button { border: 0; border-radius: 8px; background: #173951; color: white; padding: 11px 25px; font: inherit; font-weight: 700; cursor: pointer; }
    .document { max-width: 210mm; margin: 0 auto 30px; padding: 15mm 13mm; background: white; box-shadow: 0 8px 35px #17395118; }
    .letterhead { display: flex; justify-content: space-between; align-items: center; gap: 25px; padding-bottom: 18px; border-bottom: 3px solid #ad7e40; }
    .brand { font-size: 18px; font-weight: 750; color: #173951; }
    .logos { display: flex; gap: 10px; align-items: center; flex-wrap: wrap; }
    .logos img { max-width: 115px; max-height: 55px; object-fit: contain; }
    .title-row { display: flex; justify-content: space-between; align-items: center; gap: 18px; padding: 22px 0; }
    h1 { font-size: 32px; line-height: 1.25; margin: 0 0 6px; color: #173951; }
    h2 { color: #173951; font-size: 15px; margin: 24px 0 10px; break-after: avoid; }
    p { margin: 3px 0; }
    .muted, .label { color: #65778a; font-size: 10px; }
    .reference { text-align: end; }
    .reference strong { font-size: 15px; }
    .info { width: 100%; border-collapse: collapse; margin-bottom: 22px; table-layout: fixed; }
    .info td { background: #f3f6f9; vertical-align: top; padding: 13px 16px; border-inline-start: 3px solid #dce5ed; overflow-wrap: anywhere; }
    .info strong { font-size: 14px; }
    .badge { display: inline-block; border: 1px solid #238169; color: #17644f; padding: 3px 10px; border-radius: 4px; font-weight: 700; margin-top: 8px; }
    .items, .payments { width: 100%; border-collapse: collapse; table-layout: fixed; }
    thead { display: table-header-group; }
    th { background: #173951; color: #fff; font-weight: 600; text-align: start; padding: 10px 7px; font-size: 10px; }
    td { overflow-wrap: anywhere; }
    .items td, .payments td { border-bottom: 1px solid #dce5ed; padding: 11px 7px; vertical-align: top; }
    .items tbody tr:nth-child(even), .payments tbody tr:nth-child(even) { background: #f7f9fb; }
    .items tr, .payments tr { break-inside: avoid; }
    .number { width: 5%; text-align: center; }
    .qty { width: 12%; }
    .money { width: 18%; text-align: end; font-variant-numeric: tabular-nums; }
    .item-name { display: block; font-size: 12px; font-weight: 700; color: #173951; }
    .item-photo { max-height: 60px; max-width: 85px; object-fit: contain; margin-top: 7px; }
    .item-notes { margin: 5px 0 0; padding-inline-start: 15px; font-size: 10px; color: #526579; white-space: pre-wrap; }
    .original-price { margin-top: 5px; font-size: 9px; color: #65778a; }
    .summary { width: 48%; margin: 18px 0 0; margin-inline-start: auto; border-collapse: collapse; break-inside: avoid; }
    .summary td { padding: 7px 11px; border-bottom: 1px solid #dce5ed; }
    .summary td:last-child { text-align: end; font-weight: 700; }
    .summary .grand td { background: #173951; color: white; font-size: 16px; padding: 13px 11px; border: 0; }
    .terms { padding-inline-start: 20px; margin: 0; }
    .terms li { padding: 3px 0; break-inside: avoid; }
    .note { white-space: pre-wrap; overflow-wrap: anywhere; background: #f7f9fb; border-inline-start: 3px solid #ad7e40; padding: 12px 15px; }
    .acceptance { border: 1px solid #dce5ed; margin-top: 24px; padding: 12px 16px; break-inside: avoid; }
    .signature { display: flex; justify-content: space-between; gap: 20px; padding: 16px 0 5px; color: #65778a; }
    footer { border-top: 1px solid #dce5ed; text-align: center; padding-top: 12px; margin-top: 24px; font-size: 10px; color: #65778a; break-inside: avoid; }
    @media screen and (max-width: 650px) { .document { padding: 20px 12px; } .brand { font-size: 14px; } h1 { font-size: 25px; } th, .items td { padding: 8px 4px; } .summary { width: 70%; } .logos img { max-width: 70px; } }
    @media print { body { background: white; print-color-adjust: exact; -webkit-print-color-adjust: exact; } .toolbar { display: none; } .document { max-width: none; margin: 0; padding: 0; box-shadow: none; } a { text-decoration: none; color: inherit; } }
</style>
</head>
<body>
@php
    $branch = $priceQuote->branch;
    $currency = $priceQuote->currency?->code;
    $live = $priceQuote->is_current ? $priceQuote : $priceQuote->root;
    $logos = $branch?->quote_header_images ?: array_filter([$branch?->logo_url]);
    $accepted = (int) $live?->accepted_version_id === (int) $priceQuote->id;
@endphp
<div class="toolbar"><span>{{ __('quotations.print_hint') }}</span><button type="button" onclick="window.print()">{{ __('external_purchases.print') }} / PDF</button></div>
<main class="document">
    <header class="letterhead">
        <div><div class="brand">{{ $branch?->localized_name ?: config('app.name') }}</div>@foreach($branch?->localized_address_lines ?? [] as $line)<p class="muted">{{ $line }}</p>@endforeach</div>
        @if($logos)<div class="logos">@foreach($logos as $logo)<img src="{{ $logo }}" alt="{{ $branch?->localized_name }}">@endforeach</div>@endif
    </header>
    <div class="title-row">
        <div><h1>{{ __('quotations.quotation') }}</h1><p class="muted">{{ $priceQuote->tender?->localized_title }}</p>@if($accepted)<span class="badge">✓ {{ __('quotations.accepted_option') }}</span>@endif</div>
        <div class="reference"><strong dir="ltr">{{ $priceQuote->number }}</strong><p>{{ __('tenders.quote_date') }}: <bdi>{{ $priceQuote->date->format('Y-m-d') }}</bdi></p><p class="muted">{{ __('quotations.version') }} <bdi>{{ preg_replace('/^.*-(R\d+)$/', '$1', $priceQuote->number) }}</bdi></p></div>
    </div>
    <table class="info"><tr>
        <td><div class="label">{{ __('quotations.customer') }}</div><strong>{{ $priceQuote->customer?->localized_name }}</strong><p>{{ $priceQuote->customer?->address }}</p><p dir="ltr">{{ $priceQuote->customer?->phone }}</p><p>{{ $priceQuote->customer?->email }}</p></td>
        <td><div class="label">{{ __('tenders.quote_tender') }}</div><strong>{{ $priceQuote->tender?->localized_title ?: __('quotations.quotation') }}</strong>@if($priceQuote->tender)<p dir="ltr">{{ $priceQuote->tender->number }}</p>@endif<p>{{ __('tenders.tender_currency') }}: <bdi>{{ $currency }}</bdi></p>@if($priceQuote->validity_weeks)<p>{{ __('tenders.quote_note_validity', ['weeks' => $priceQuote->validity_weeks]) }}</p>@endif</td>
    </tr></table>
    <table class="items">
        <thead><tr><th class="number">#</th><th>{{ __('external_purchases.po_item_description') }}</th><th class="qty">{{ __('warehouse.voucher_item_quantity') }}</th><th class="money">{{ __('accounting.invoice_item_unit_price') }}<br><bdi>{{ $currency }}</bdi></th><th class="money">{{ __('accounting.invoice_item_total') }}<br><bdi>{{ $currency }}</bdi></th></tr></thead>
        <tbody>@foreach($priceQuote->items as $item)
            <tr><td class="number">{{ $loop->iteration }}</td><td><span class="item-name">{{ $item->material?->localized_name }}</span>
                @if($item->material?->code)<small class="muted" dir="ltr">{{ $item->material->code }}</small>@endif
                @if($item->notes)<ul class="item-notes">@foreach($item->notes as $note)<li>{{ $note }}</li>@endforeach</ul>@endif
                @if($item->material?->photo_url)<img class="item-photo" src="{{ $item->material->photo_url }}" alt="">@endif
                @if($item->item_currency_id && $item->item_currency_id !== $priceQuote->currency_id)<p class="original-price">{{ __('quotations.original_price') }}: <bdi>{{ number_format($item->unit_price, 3) }} {{ $item->itemCurrency?->code }}</bdi></p>@endif
            </td><td class="qty"><bdi>{{ number_format($item->quantity, 3) }}</bdi><br><small class="muted">{{ $item->unit?->localized_name ?: $item->unit?->symbol }}</small></td><td class="money"><bdi>{{ number_format($priceQuote->convertedUnitPrice($item), 3) }}</bdi></td><td class="money"><strong><bdi>{{ number_format(round($priceQuote->convertedUnitPrice($item) * $item->quantity, 3), 3) }}</bdi></strong></td></tr>
        @endforeach</tbody>
    </table>
    <table class="summary">
        <tr><td>{{ __('tenders.quote_subtotal') }}</td><td><bdi>{{ number_format($priceQuote->subtotal, 3) }} {{ $currency }}</bdi></td></tr>
        @if($priceQuote->discount_amount > 0)<tr><td>{{ __('tenders.quote_discount') }} @if($priceQuote->discount_type === 'percent')<bdi>({{ (float) $priceQuote->discount_value }}%)</bdi>@endif</td><td><bdi>− {{ number_format($priceQuote->discount_amount, 3) }} {{ $currency }}</bdi></td></tr>@endif
        <tr class="grand"><td>{{ __('tenders.quote_total') }}</td><td><bdi>{{ number_format($priceQuote->total, 3) }} {{ $currency }}</bdi></td></tr>
    </table>
    @if($priceQuote->installments->isNotEmpty())
        <h2>{{ __('tenders.quote_print_installments') }}</h2>
        <table class="payments"><thead><tr><th>{{ __('tenders.installment_description') }}</th><th class="qty">{{ __('tenders.installment_percentage') }}</th><th class="money">{{ __('quotations.amount_due') }} <bdi>{{ $currency }}</bdi></th></tr></thead><tbody>
        @php($allocated = 0)
        @foreach($priceQuote->installments as $installment)
            @php($amount = $loop->last ? round((float) $priceQuote->total - $allocated, 3) : round((float) $priceQuote->total * (float) $installment->percentage / 100, 3))
            @php($allocated += $amount)
            <tr><td>{{ $installment->description }}</td><td><bdi>{{ number_format($installment->percentage, 2) }}%</bdi></td><td class="money"><bdi>{{ number_format($amount, 3) }}</bdi></td></tr>
        @endforeach
        </tbody></table>
    @endif
    <h2>{{ __('quotations.commercial_terms') }}</h2>
    <ol class="terms">@foreach($priceQuote->very_important_notes as $line)<li>{{ $line }}</li>@endforeach</ol>
    @if($priceQuote->notes)<h2>{{ __('quotations.notes') }}</h2><div class="note">{{ $priceQuote->notes }}</div>@endif
    <div class="acceptance"><strong>{{ __('quotations.acceptance') }}</strong><div class="signature"><span>{{ __('quotations.signature') }}: ____________________</span><span>{{ __('tenders.quote_date') }}: ______________</span></div></div>
    <footer><p>{{ __('quotations.thank_you') }}</p><p>{{ $branch?->localized_name }} @if($branch?->phone) · <bdi>{{ $branch->phone }}</bdi>@endif @if($branch?->fax) · Fax: <bdi>{{ $branch->fax }}</bdi>@endif</p><p dir="ltr">{{ $priceQuote->number }}</p></footer>
</main>
</body>
</html>
