{{-- Спецификация, the company's Excel sheet (Letter) that goes with the red proforma: measured from its own PDF.
     Times = Liberation Serif (resources/fonts, put there by the build); without it DejaVu Serif. --}}
@php
    $num = fn ($v, int $max = 2) => \App\Support\Invoices\DocumentDesign::num($v, $max);
    $money = $doc->currency === 'RUB' ? 'рубли' : $doc->currency;
    $total = $doc->grandTotal();
    // a line under the good's name (what kind of product it is): the name and it are two rows, the other cells span both
    $noted = collect($doc->lines)->contains(fn ($l) => trim((string) ($l['note'] ?? '')) !== '');
    $fonts = array_filter(['Regular' => 'normal; font-weight: normal', 'Bold' => 'normal; font-weight: bold', 'Italic' => 'italic; font-weight: normal'],
        fn ($f) => is_file(resource_path("fonts/LiberationSerif-{$f}.ttf")), ARRAY_FILTER_USE_KEY);
@endphp
<!doctype html>
<html lang="ru">
<head>
<meta charset="utf-8">
<title>Спецификация № {{ $doc->number }}</title>
<style>
    @foreach($fonts as $f => $style)
    @font-face { font-family: 'Doc Serif'; font-style: {!! $style !!}; src: url('{{ resource_path("fonts/LiberationSerif-{$f}.ttf") }}') format('truetype'); }
    @endforeach
    @page { margin: 56pt 54.28pt 36pt 49.64pt; }
    * { font-family: {!! count($fonts) === 3 ? "'Doc Serif', " : '' !!}'DejaVu Serif', serif; }
    body { margin: 0; font-size: 8.03pt; line-height: 10.2pt; color: #000; }
    table { border-collapse: collapse; border-spacing: 0; }
    td, th { padding: 0; font-weight: normal; }
    .head { position: relative; height: 68.8pt; font-style: italic; }
    .head div { position: absolute; white-space: nowrap; }
    .items { width: 508.08pt; }
    .items th, .items td { border: .73pt solid #808080; font-size: 7.3pt; line-height: 9.5pt; text-align: center; vertical-align: middle; }
    .items th { height: 31.6pt; }
    .items td { height: 33.8pt; }
    .items .a { font-family: Helvetica, 'DejaVu Sans', sans-serif; font-size: 6.57pt; line-height: 8pt; }
    .items td.r { text-align: right; padding-right: 3.4pt; }
    .items tr, .keep { page-break-inside: avoid; }
    .items tr.two td { height: 16.9pt; }
    .items tr.two td.nm { line-height: 8.6pt; }
    .items tr.sum td { height: 8.76pt; line-height: 8.4pt; font-weight: bold; }
    .words { margin-top: 37.5pt; width: 508pt; }
    .words td { vertical-align: top; height: 30.6pt; }
    .words .k { width: 73pt; padding-left: 2.2pt; }
    .words b { text-decoration: underline; }
    .sign { position: relative; height: 205pt; margin-top: 10.2pt; }
    .sign div, .sign img { position: absolute; }
</style>
</head>
<body>
<div class="head">
    @foreach(array_filter([['Спецификация №', $doc->number, $doc->doc_date->format('d.m.Y')], $doc->contract_number ? ['к Контракту №', $doc->contract_number, $doc->contract_date] : null]) as $i => $row)
        <div style="top: {{ 8.6 + 10.22 * $i }}pt; left: 240.9pt;">{{ $row[0] }}</div>
        <div style="top: {{ 8.6 + 10.22 * $i }}pt; left: 303.4pt; width: 100pt; text-align: center;">{{ $row[1] }}</div>
        <div style="top: {{ 8.6 + 10.22 * $i }}pt; left: 419.8pt;">от</div>
        <div style="top: {{ 8.6 + 10.22 * $i }}pt; left: 461.4pt; font-size: 7.3pt;">{{ $row[2] }}</div>
    @endforeach
</div>
<table class="items">
    <thead><tr>
        <th style="width: 72.27pt;">Поз№.</th><th style="width: 164.98pt;">Наименование товара</th><th style="width: 67.16pt;">Един. измер.</th><th style="width: 94.17pt;">Количество</th>
        <th style="width: 46.72pt;">Цена за ед.,<br>{{ $money }}</th><th style="width: 57.67pt;">Общая сумма,<br>{{ $money }}</th>
    </tr></thead>
    <tbody>
    @foreach($doc->lines as $l)
        @if($noted)
            <tr class="two"><td rowspan="2">{{ $l['n'] }}</td><td class="nm">{{ $l['description'] }}</td><td rowspan="2">{{ $l['uom'] ?? '' }}</td><td rowspan="2" class="r" style="padding-right: 4.4pt;">{{ $num($l['quantity'], 3) }}</td><td rowspan="2" class="r">{{ $num($l['unit_price'], 4) }}</td><td rowspan="2" class="r">{{ $num($l['total']) }}</td></tr>
            <tr class="two"><td class="nm">{{ $l['note'] ?? '' }}</td></tr>
        @else
            <tr><td>{{ $l['n'] }}</td><td class="a">{{ $l['description'] }}</td><td>{{ $l['uom'] ?? '' }}</td><td class="a r" style="padding-right: 4.4pt;">{{ $num($l['quantity'], 3) }}</td><td class="r">{{ $num($l['unit_price'], 4) }}</td><td class="r">{{ $num($l['total']) }}</td></tr>
        @endif
    @endforeach
    @foreach(array_filter(['Фрахт:' => (float) $doc->freight, 'Страхование:' => (float) $doc->insurance]) as $label => $v)
        <tr class="sum"><td class="r" colspan="5" style="padding-right: 1.4pt;">{{ $label }}</td><td class="r">{{ $num($v) }}</td></tr>
    @endforeach
    <tr class="sum"><td class="r" colspan="5" style="padding-right: 1.4pt;">ИТОГО:</td><td class="r">{{ $num($total) }}</td></tr>
    </tbody>
</table>
<table class="words">
    <tr><td class="k">Итого:</td><td style="padding-top: 4.4pt; height: 26.2pt;"><b>{{ \App\Support\RuMoney::words($total, $doc->currency) }}</b></td></tr>
    @foreach(array_filter(['Условия оплаты:' => $doc->payment_terms, 'Срок поставки:' => $doc->delivery_terms, 'Примечание:' => $doc->notes]) as $label => $v)
        <tr><td class="k">{{ $label }}</td><td><b>{!! nl2br(e($v)) !!}</b></td></tr>
    @endforeach
</table>
<div class="sign keep">
    @if($marks['signature'] ?? null)<img src="{{ $marks['signature'] }}" alt="" style="left: 16pt; top: 18.2pt; height: 36.6pt; max-width: 90pt;">@endif
    @if($marks['stamp'] ?? null)<img src="{{ $marks['stamp'] }}" alt="" style="left: 68.7pt; top: 104pt; height: 105.6pt;">@endif
    @foreach([[2.2, 'От ПРОДАВЦА', $doc->seller_signatory], [308.8, 'От ПОКУПАТЕЛЯ', $doc->buyer_signatory]] as [$x, $side, $who])
        <div style="left: {{ $x }}pt; top: 0;">{{ $side }}</div>
        <div style="left: {{ $x }}pt; top: 51.1pt;">_________________</div>
        <div style="left: {{ $x }}pt; top: 61.3pt;">подпись</div>
        <div style="left: {{ $x }}pt; top: 72.2pt; width: 195pt;">{{ $who }}</div>
    @endforeach
</div>
</body>
</html>
