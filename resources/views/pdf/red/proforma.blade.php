{{-- Proforma Invoice in the red design (A4), also used by the commercial invoice: chosen per company with the setting documents.design = red.
     Measured from the company's own draft PDF; Helvetica, letters it has not (ə, Cyrillic) come from DejaVu Sans.
     Freight and insurance are printed only when they have an amount. --}}
@php
    $docTitle ??= 'PROFORMA INVOICE';
    $cur = $doc->currency;
    $num = fn ($v, int $max = 2) => \App\Support\Invoices\DocumentDesign::num($v, $max);
    $block = fn ($text) => collect(preg_split('/\R/', trim((string) $text)))->map(fn ($l) => e(trim($l)))->implode('<br>');
    $date = $doc->doc_date->format('d.m.Y');
    $meta = array_filter(['Inv. Number:' => $doc->number, 'Inv. Date:' => $date, 'Contract N:' => $doc->contract_number, 'Cont. Date:' => $doc->contract_date]);
    $sums = [['Subtotal ('.$cur.'):', $num($doc->linesTotal())]];
    foreach (['Freight:' => $doc->freight, 'Insurance:' => $doc->insurance] as $label => $v) {
        if ((float) $v) {
            $sums[] = [$label, $num($v)];
        }
    }
    foreach ($doc->extra_rows ?? [] as $x) {
        $sums[] = [$x['label'].':', (float) $x['amount'] ? $num($x['amount']) : '-'];
    }
    // commercial invoice: what the buyer has paid and what is left, from the order's payments
    $pay = \App\Support\Invoices\InvoicePayments::for($doc);
    $final = [];
    if ($pay) {
        if (count($sums) > 1 || $pay['due'] === null) {
            $sums[] = ['TOTAL ('.$cur.'):', $num($doc->grandTotal())];
        }
        foreach ($pay['paid'] as $c => $v) {
            $sums[] = ['Paid ('.$c.'):', $num($v)];
        }
        if ($pay['value'] !== null && array_keys($pay['paid']) !== [$cur]) {
            $sums[] = ['Paid in '.$cur.':', $num($pay['value'])];
        }
        $final = $pay['due'] === null ? [] : ['To be paid ('.$cur.'):', $num($pay['due'])];
    } else {
        $final = ['TOTAL ('.$cur.'):', $num($doc->grandTotal())];
    }
    $wide = $pay ? 14 : 0;   // «To be paid (RUB):» needs more room than «TOTAL (RUB):»
    $terms = array_filter([$doc->payment_terms ? 'Payment Terms: '.$doc->payment_terms : null, $doc->delivery_terms ? 'Delivery  Terms: '.$doc->delivery_terms : null, $doc->notes]);
@endphp
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>{{ $docTitle }} {{ $doc->number }}</title>
<style>
    @page { margin: 40pt 51pt 36pt 51pt; }
    * { font-family: Helvetica, 'DejaVu Sans', sans-serif; }
    body { margin: 0; font-size: 8.5pt; line-height: 12pt; color: #000; }
    table { border-collapse: collapse; border-spacing: 0; }
    td, th { padding: 0; vertical-align: middle; }
    .title { position: relative; height: 28pt; border-bottom: 1.4pt solid #c0504d; }
    .title div { position: absolute; top: 2pt; font-size: 18pt; line-height: 20pt; font-weight: bold; white-space: nowrap; }
    .meta { margin: 18.3pt 0 0 319.3pt; }
    .meta td { height: 14.4pt; border: .6pt solid #404040; line-height: 10pt; }
    .meta .k { width: 75.4pt; padding-left: 6pt; font-size: 8pt; }
    .meta .v { width: 85.4pt; padding-right: 6pt; text-align: right; font-weight: bold; }
    .red { background: #c0504d; color: #fff; font-weight: bold; }
    .parties { margin-top: 26pt; }
    .parties td { border: .6pt solid #404040; }
    .parties .red, .terms .red { height: 15.4pt; padding-left: 8pt; line-height: 10pt; }
    .parties .b { height: 79.2pt; vertical-align: top; padding: 2.4pt 4pt 0 8pt; }
    .parties .gap { border-top: 0; border-bottom: 0; }
    .items { margin-top: 28pt; }
    .items th { height: 21.4pt; font-size: 8pt; line-height: 10pt; text-align: center; border: .6pt solid #404040; }
    .items td { height: 23.4pt; line-height: 10.2pt; text-align: center; border: .6pt solid #404040; }
    .items td.l { text-align: left; padding: 2pt 6pt; height: 19.4pt; }
    .items td.r { text-align: right; padding-right: 6pt; }
    .items tr, .keep { page-break-inside: avoid; }
    .bottom { margin-top: 24pt; width: 493.3pt; }
    .bottom > tbody > tr > td, .bottom > tr > td { vertical-align: top; }
    .terms td, .sums td { border: .6pt solid #404040; }
    .terms .t { height: 35.4pt; padding: 1.5pt 8pt 3pt; font-weight: bold; line-height: 15pt; vertical-align: top; }
    .sums td { height: 19.4pt; line-height: 10.2pt; }
    .sums .k { width: 63.4pt; padding-left: 6pt; }
    .sums .v { width: 73.4pt; padding-right: 6pt; text-align: right; }
    .sums .total td { font-weight: bold; }
    .sums .total .v { background: #f2dcdb; }
    .sums .due td { border-bottom: 2.2pt solid #262626; }
    .sign { position: relative; height: 112pt; margin-top: 34pt; }
    .sign div, .sign img { position: absolute; }
    .sign .box { top: 0; height: 111.4pt; border: .6pt solid #404040; }
    .sign .s { top: 5pt; font-size: 7pt; line-height: 8.4pt; }
</style>
</head>
<body>
<div class="title"><div style="left: 0;">{{ $doc->heading }}</div><div style="right: 0;">{{ $docTitle }}</div></div>
<table class="meta">
    @foreach($meta as $label => $v)
        <tr><td class="k">{{ $label }}</td><td class="v">{{ $v }}</td></tr>
    @endforeach
</table>

<table class="parties">
    <tr><td class="red" style="width: 231pt;">SELLER:</td><td class="gap" style="width: 13.4pt;"></td><td class="red" style="width: 231pt;">CUSTOMER:</td></tr>
    <tr><td class="b">{!! $block($doc->seller_block) !!}</td><td class="gap"></td><td class="b">{!! $block($doc->customer_block) !!}</td></tr>
</table>

<table class="items">
    <thead><tr>
        <th class="red" style="width: 33.4pt;">Item #</th><th class="red" style="width: 224.7pt;">Description</th><th class="red" style="width: 47.4pt;">QTY</th><th class="red" style="width: 35.4pt;">UOM</th>
        <th class="red" style="width: 69.4pt;">Unit Price {{ $cur }}</th><th class="red" style="width: 79.4pt;">Total Price {{ $cur }}</th>
    </tr></thead>
    <tbody>
    @foreach($doc->lines as $l)
        <tr><td>{{ $l['n'] }}</td><td class="l">{{ $l['description'] }}</td><td class="r">{{ $num($l['quantity'], 3) }}</td><td>{{ $l['uom'] ?? '' }}</td><td class="r">{{ $num($l['unit_price'], 4) }}</td><td class="r">{{ $num($l['total']) }}</td></tr>
    @endforeach
    </tbody>
</table>

<div class="keep">
<table class="bottom"><tr>
    <td style="width: {{ 343.3 - $wide }}pt;">
        <table class="terms">
            <tr><td class="red" style="width: {{ 320.7 - $wide }}pt;">Special Notes, Terms of Sale</td></tr>
            <tr><td class="t">{!! collect($terms)->map(fn ($t) => str_replace('  ', '&nbsp; ', nl2br(e($t))))->implode('<br>') !!}</td></tr>
        </table>
    </td>
    <td>
        <table class="sums">
            @foreach($sums as [$label, $v])
                <tr><td class="k" style="width: {{ 63.4 + $wide }}pt;">{{ $label }}</td><td class="v">{{ $v }}</td></tr>
            @endforeach
            @if($pay && $final)<tr><td class="k">&nbsp;</td><td class="v"></td></tr>@endif
            @if($final)<tr @class(['total', 'due' => $pay])><td class="k">{{ $final[0] }}</td><td class="v">{{ $final[1] }}</td></tr>@endif
        </table>
    </td>
</tr></table>
<div class="sign">
    <div class="box" style="left: 0; width: 305.2pt;"></div>
    <div class="box" style="left: 305.8pt; width: 186.8pt;"></div>
    <div class="s" style="left: 6pt;">Signature</div>
    <div class="s" style="left: 311.8pt;">Date</div>
    <div style="left: 305.8pt; width: 187.4pt; top: 53.5pt; text-align: center; font-size: 9pt; line-height: 10.8pt;">{{ $date }}</div>
    @if($marks['signature'] ?? null)<img src="{{ $marks['signature'] }}" alt="" style="left: 36pt; top: 23pt; height: 67pt; max-width: 100pt;">@endif
    @if($marks['stamp'] ?? null)<img src="{{ $marks['stamp'] }}" alt="" style="left: 150pt; top: 7pt; height: 99pt;">@endif
</div>
</div>
</body>
</html>
