{{-- Proforma Invoice, the red Excel sheet (Letter), also used by the commercial invoice: chosen per company with the setting documents.design = red.
     Measured from the company's own PDF; Arial = Helvetica here, letters it has not (ə, Cyrillic) come from DejaVu Sans. --}}
@php
    $docTitle ??= 'PROFORMA INVOICE';
    $cur = $doc->currency;
    $num = fn ($v, int $max = 2) => \App\Support\Invoices\DocumentDesign::num($v, $max);
    $block = fn ($text) => collect(preg_split('/\R/', trim((string) $text)))->map(fn ($l) => filter_var(trim($l), FILTER_VALIDATE_EMAIL) ? '<span class="mail">'.e(trim($l)).'</span>' : e($l))->implode('<br>');
    $date = $doc->doc_date->format('d.m.Y');
@endphp
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>{{ $docTitle }} {{ $doc->number }}</title>
<style>
    @page { margin: 56pt 50.28pt 36pt 49.29pt; }
    * { font-family: Helvetica, 'DejaVu Sans', sans-serif; }
    body { margin: 0; font-size: 9.3pt; line-height: 12.09pt; color: #000; }
    table { border-collapse: collapse; border-spacing: 0; width: 512.43pt; }
    td, th { padding: 0; }
    .head { position: relative; height: 135.58pt; }
    .head div { position: absolute; white-space: nowrap; }
    .title { top: 2pt; font-size: 18.6pt; line-height: 22pt; font-weight: bold; color: #404040; }
    .meta { font-size: 7.44pt; line-height: 11.16pt; font-weight: bold; font-style: italic; text-align: right; }
    .bar { position: relative; height: 15.81pt; width: 510.57pt; background: #c0504d; border: .93pt solid #808080; }
    .bar div { position: absolute; top: 2.1pt; color: #fff; font-size: 8.37pt; line-height: 10pt; font-weight: bold; }
    .parties td { height: 106.95pt; vertical-align: top; }
    .parties div { position: relative; top: -1.2pt; }
    .mail { color: #336887; text-decoration: underline; }
    .items th { height: 21.9pt; background: #c0504d; color: #fff; font-size: 8.37pt; line-height: 10pt; font-weight: bold; text-align: center; vertical-align: middle; border: .93pt solid #808080; border-bottom-color: #000; }
    .items td { height: 31.1pt; font-size: 8.37pt; line-height: 10pt; text-align: center; vertical-align: middle; border: .93pt solid #000; padding: 0 3pt; }
    .items td.r { text-align: right; padding-right: 4.4pt; }
    .items tr, .keep { page-break-inside: avoid; }
    .bottom { margin-top: 35.8pt; }
    .bottom td { height: 15.81pt; line-height: 12pt; vertical-align: middle; }
    .bottom .b { border-left: .93pt solid #b2b2b2; border-right: .93pt solid #b2b2b2; font-weight: bold; padding-left: 10.2pt; }
    .bottom .h { background: #c0504d; color: #fff; border: .93pt solid #b2b2b2; }
    .bottom .last { border-bottom: .93pt solid #b2b2b2; }
    .bottom .v { border: .93pt solid #b2b2b2; text-align: right; padding-right: 4.6pt; }
    .sign { margin-top: 61.4pt; }
    .sign td { height: 34.2pt; border: .93pt solid #b2b2b2; font-size: 7.44pt; line-height: 9pt; vertical-align: top; }
    .marks { position: relative; height: 146pt; }
    .marks img { position: absolute; }
</style>
</head>
<body>
<div class="head">
    <div class="title" style="left: 3.7pt;">{{ $doc->heading }}</div>
    <div class="title" style="right: 3.4pt;">{{ $docTitle }}</div>
    @foreach(array_filter(['Inv. Number:' => $doc->number, 'Inv. Date:' => $date, 'Contract N:' => $doc->contract_number, 'Cont. Date:' => $doc->contract_date]) as $label => $v)
        <div class="meta" style="top: {{ 42.8 + 11.16 * $loop->index }}pt; right: 80.2pt;">{{ $label }}</div>
        <div class="meta" style="top: {{ 42.8 + 11.16 * $loop->index }}pt; right: 2.2pt;">{{ $v }}</div>
    @endforeach
</div>
<div class="bar"><div style="left: 10.23pt;">SELLER:</div><div style="left: 362.7pt;">CUSTOMER:</div></div>
<table class="parties"><tr><td style="width: 352.47pt; padding-left: 11.16pt;"><div>{!! $block($doc->seller_block) !!}</div></td><td><div>{!! $block($doc->customer_block) !!}</div></td></tr></table>

<table class="items">
    <thead><tr>
        <th style="width: 41.85pt;">Item #</th><th style="width: 218.55pt;">Description</th><th style="width: 48.36pt;">QTY</th><th style="width: 48.36pt;">UOM</th>
        <th style="width: 72.54pt;">Unit Price {{ $cur }}</th><th style="width: 76.26pt;">Total Price {{ $cur }}</th>
    </tr></thead>
    <tbody>
    @foreach($doc->lines as $l)
        <tr><td>{{ $l['n'] }}</td><td>{{ $l['description'] }}</td><td class="r">{{ $num($l['quantity'], 3) }}</td><td>{{ $l['uom'] ?? '' }}</td><td class="r">{{ $num($l['unit_price'], 4) }}</td><td class="r">{{ $num($l['total']) }}</td></tr>
    @endforeach
    </tbody>
</table>

@php
    $terms = array_filter([$doc->payment_terms ? 'Payment Terms: '.$doc->payment_terms : null, $doc->delivery_terms ? 'Delivery  Terms: '.$doc->delivery_terms : null, $doc->notes]);
@endphp
<div class="keep">
<table class="bottom">
    <tr><td class="b h" style="width: 300.7pt;">Special Notes, Terms of Sale</td><td style="width: 51.15pt;"></td><td style="width: 70.68pt;">Subtotal ({{ $cur }}):</td><td class="v">{{ $num($doc->linesTotal()) }}</td></tr>
    <tr><td class="b last" rowspan="{{ 3 + count($doc->extra_rows ?? []) }}" style="vertical-align: top; line-height: 16.74pt; padding-top: 0;">{!! collect($terms)->map(fn ($t) => str_replace('  ', '&nbsp; ', nl2br(e($t))))->implode('<br>') !!}</td><td></td><td>Freight:</td><td class="v">{{ (float) $doc->freight ? $num($doc->freight) : '-' }}</td></tr>
    <tr><td></td><td>Insurance:</td><td class="v">{{ (float) $doc->insurance ? $num($doc->insurance) : '-' }}</td></tr>
    @foreach($doc->extra_rows ?? [] as $x)
        <tr><td></td><td>{{ $x['label'] }}:</td><td class="v">{{ (float) $x['amount'] ? $num($x['amount']) : '-' }}</td></tr>
    @endforeach
    <tr><td></td><td>TOTAL ({{ $cur }}):</td><td class="v">{{ $num($doc->grandTotal()) }}</td></tr>
</table>
<table class="sign"><tr>
    <td style="width: 310.1pt; padding: .4pt 0 0 1.4pt;">Signature</td>
    <td style="padding: .4pt 0 0 16.3pt;">Date<div style="padding: 15.2pt 0 0 52.2pt;">{{ $date }}</div></td>
</tr></table>
@if($marks['signature'] ?? $marks['stamp'] ?? null)
<div class="marks">
    @if($marks['signature'] ?? null)<img src="{{ $marks['signature'] }}" alt="" style="left: 42.3pt; top: 18.1pt; max-width: 110pt; height: 41.57pt;">@endif
    @if($marks['stamp'] ?? null)<img src="{{ $marks['stamp'] }}" alt="" style="left: 282.5pt; top: 11.5pt; height: 134.2pt;">@endif
</div>
@endif
</div>
</body>
</html>
