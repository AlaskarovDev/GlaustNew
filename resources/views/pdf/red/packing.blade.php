{{-- Packing List in the red design (Letter): measured from the company's own PL sheet. The table goes on over the pages without
     repeating its header; under it the sums of net and gross, the totals, the signature box, the signature and the stamp. --}}
@php
    use App\Support\Invoices\DocumentDesign;
    use App\Support\Packing\PackingTable;

    $t = $doc->packing_table ?? ['columns' => [], 'rows' => [], 'totals' => []];
    $cols = $t['columns'];
    $nc = max(1, count($cols));
    $roles = array_column($cols, 'role');
    $sum = PackingTable::totals($t);
    $w = $nc > 10 ? 690.6 : 510.6;   // many columns: the sheet lies on its side
    $date = $doc->doc_date;
    $meta = array_filter(['Inv. Number:' => $doc->number, 'Inv. Date:' => $date->format('d.m.Y'), 'Contract N:' => $doc->contract_number, 'Cont. Date:' => $doc->contract_date]);
    $block = fn ($text) => collect(preg_split('/\R/', trim((string) $text)))->map(fn ($l) => filter_var(trim($l), FILTER_VALIDATE_EMAIL) ? '<span class="mail">'.e(trim($l)).'</span>' : e(trim($l)))->implode('<br>');

    // figures with a comma, as the sheet writes them: 230.59 → 230,59
    $cell = function (string $v, string $role) {
        if (! in_array($role, ['quantity', 'net', 'gross'], true) || ! str_contains($v, '.') || ($n = PackingTable::number($v)) === null) {
            return $v;
        }

        return number_format($n, strlen($v) - strrpos($v, '.') - 1, ',', '');
    };
    $rows = array_map(fn ($r) => ['kind' => $r['kind'], 'cells' => array_map(fn ($v, $i) => $cell((string) $v, $roles[$i] ?? 'other'), $r['cells'], array_keys($r['cells']))], $t['rows']);
    $left = array_map(fn ($c) => $c['role'] === 'description' || ($c['role'] === 'other' && preg_match('/film|type|product|material|name|description/i', $c['label']) && ! preg_match('/code|number|№/iu', $c['label'])), $cols);

    // the widths by what is in the columns; smaller type only when they do not fit
    $word = fn (string $v) => max([0, ...array_map('mb_strlen', preg_split('/\s+/u', $v))]);
    $need = $want = [];
    foreach ($cols as $i => $c) {
        $cells = array_map(fn ($r) => $r['kind'] === 'note' ? '' : (string) ($r['cells'][$i] ?? ''), $rows);
        $need[$i] = max(2, $word($c['label']) * .9, ...array_map($word, $cells));
        $want[$i] = max($need[$i], min(44, max([mb_strlen($c['label']) * .6, ...array_map('mb_strlen', $cells)])));
    }
    $size = 9.2;
    $width = fn (array $chars, float $s) => array_map(fn ($n) => $n * $s * .6 + 5, $chars);
    while ($size > 4.5 && array_sum($width($need, $size)) > $w) {
        $size -= .2;
    }
    $min = $width($need, $size);
    $extra = array_map(fn ($a, $b) => max(0, $a - $b), $width($want, $size), $min);
    $room = max(0, $w - array_sum($min));
    $share = array_sum($extra) > 0 ? min(1, $room / array_sum($extra)) : 0;
    $rest = max(0, $room - array_sum($extra)) / $nc;
    $widths = array_map(fn ($a, $b) => round($a + $b * $share + $rest, 2), $min, $extra);
    $scale = $size / 9.2;

    // the manufacturer's list may end with its own total: then the sums are not written twice
    $lastRow = collect($rows)->last(fn ($r) => $r['kind'] !== 'note');
    $netAt = array_search('net', $roles, true);
    $summed = $lastRow && $lastRow['kind'] === 'subtotal' && $netAt !== false && abs((PackingTable::number($lastRow['cells'][$netAt] ?? '') ?? 0) - $sum['packed']) < .01;

    // rolls: a column that counts them, else a row per reel, else the pallets
    $items = array_filter($rows, fn ($r) => $r['kind'] === 'item');
    $count = null;
    foreach ($cols as $i => $c) {
        if (preg_match('/\(RL\)|\b(rolls|reels)\b/i', $c['label'])) {
            $count = ['Total Nr of Rolls:', array_sum(array_map(fn ($r) => PackingTable::number($r['cells'][$i] ?? '') ?? 0, $items))];
            break;
        }
        if (preg_match('/\b(reel|roll)\b/i', $c['label'])) {
            $count = ['Total Nr of Rolls:', count(array_filter($items, fn ($r) => ($r['cells'][$i] ?? '') !== ''))];
        }
    }
    $count = $count && $count[1] ? $count : ($sum['pallets'] ? ['Total Nr of Pallets:', $sum['pallets']] : null);
    $plain = fn ($v) => number_format((float) $v, 2, ',', '');
    $totals = array_filter([$count, $sum['packed'] ? ['Net Weight (kg):', $plain($sum['packed'])] : null, $sum['weight'] ? ['Gross Weight (kg):', $plain($sum['weight'])] : null]);
@endphp
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>PACKING LIST {{ $doc->number }}</title>
<style>
    @page { margin: 54.28pt 50.3pt 64pt 50.1pt; }
    * { font-family: Helvetica, 'DejaVu Sans', sans-serif; }
    body { margin: 0; font-size: 9.2pt; line-height: 11.96pt; letter-spacing: .2pt; color: #000; }
    table { border-collapse: collapse; border-spacing: 0; }
    td { padding: 0; vertical-align: middle; }
    .abs { position: absolute; white-space: nowrap; }
    .head { position: relative; height: 105.8pt; }
    .head .t { top: 4.4pt; letter-spacing: -.2pt; font-size: 18.4pt; line-height: 20pt; font-weight: bold; color: #404040; }
    .head .m { letter-spacing: 0; font-size: 7.36pt; line-height: 11.04pt; font-weight: bold; font-style: italic; text-align: right; }
    .red { background: #c0504d; color: #fff; font-weight: bold; }
    .bar td { height: 16.56pt; border: .92pt solid #7f7f7f; font-size: 8.28pt; line-height: 10pt; letter-spacing: 0; vertical-align: top; }
    .bar div { padding-top: 1.6pt; }
    .parties { margin-top: -1.4pt; }
    .parties td { vertical-align: top; height: 71.8pt; }
    .mail { color: #336887; text-decoration: underline; }
    .items { margin-top: 9.6pt; }
    .items td { border: 1.1pt solid #000; text-align: center; font-size: {{ $size }}pt; line-height: {{ round(10.66 * $scale, 2) }}pt; height: {{ round(10.66 * $scale, 2) }}pt; }
    .items td.l { text-align: left; padding: 0 1.5pt; }
    .items .h td { height: 23.5pt; letter-spacing: 0; font-size: {{ round(8.28 * $scale, 2) }}pt; border-color: #000; }
    .items .s td { font-weight: bold; }
    .items tr, .keep { page-break-inside: avoid; }
    .items .sum td { border: 0; border-top: 1.1pt solid #000; text-align: right; padding-right: 5pt; }
    .tot td { letter-spacing: 0; font-size: 10.12pt; line-height: 12.88pt; font-weight: bold; }
    .sign { letter-spacing: 0; position: relative; height: 205pt; margin-top: 10pt; }
    .sign .box { position: absolute; top: 0; left: 0; border: 1.1pt solid #000; height: 34.6pt; }
    .sign img { position: absolute; }
</style>
</head>
<body>
<div class="head">
    <div class="abs t" style="left: 3.2pt;">{{ $doc->heading }}</div>
    <div class="abs t" style="right: 3.2pt;">PACKING LIST</div>
    @foreach($meta as $label => $v)
        <div class="abs m" style="top: {{ 44.7 + 11.04 * $loop->index }}pt; right: 89.8pt;">{{ $label }}</div>
        <div class="abs m" style="top: {{ 44.7 + 11.04 * $loop->index }}pt; right: 3.2pt;">{{ $v }}</div>
    @endforeach
</div>

@php $l = round($w * .6646, 2); @endphp
<table class="bar"><tr><td class="red" style="width: {{ $l - 1.4 }}pt;"><div style="padding-left: 10pt;">SELLER:</div></td><td class="red" style="width: {{ $w - $l - 1.4 }}pt;"><div style="padding-left: 1.8pt;">BUYER:</div></td></tr></table>
<table class="parties"><tr><td style="width: {{ $l }}pt;"><div style="padding-left: 10.6pt;">{!! $block($doc->seller_block) !!}</div></td><td style="width: {{ $w - $l }}pt;"><div style="padding-left: 2.2pt;">{!! $block($doc->customer_block) !!}</div></td></tr></table>

<table class="items">
    <tr class="h">@foreach($cols as $i => $c)<td class="red" style="width: {{ $widths[$i] - 1.1 }}pt;">{{ $c['label'] }}</td>@endforeach</tr>
    @foreach($rows as $r)
        @if($r['kind'] === 'note')
            <tr><td colspan="{{ $nc }}" class="l">{{ implode(' ', array_filter($r['cells'], fn ($v) => $v !== '')) }}</td></tr>
        @else
            <tr @class(['s' => $r['kind'] === 'subtotal'])>@foreach($r['cells'] as $i => $v)<td @class(['l' => $left[$i] ?? false])>{{ $v }}</td>@endforeach</tr>
        @endif
    @endforeach
    <tr class="sum">@foreach($roles as $role)<td>{{ $summed ? '' : ($role === 'net' && $sum['packed'] ? DocumentDesign::num($sum['packed']) : ($role === 'gross' && $sum['weight'] ? DocumentDesign::num($sum['weight']) : '')) }}</td>@endforeach</tr>
</table>

<div class="keep">
<table class="tot">
    @foreach($totals as [$label, $v])
        <tr><td style="padding-left: 2.3pt; width: {{ $count && $count[0] === 'Total Nr of Pallets:' ? 103 : 92 }}pt;">{{ $label }}</td><td>{{ $v }}</td></tr>
    @endforeach
</table>
@if($doc->notes)<div style="margin-top: 6pt;">{!! nl2br(e($doc->notes)) !!}</div>@endif
<div class="sign">
    <div class="box" style="width: {{ $w - 2.2 }}pt;"></div>
    <div class="abs" style="left: 1.4pt; top: 2pt; font-size: 7.36pt; line-height: 8.4pt;">Signature</div>
    <div class="abs" style="left: {{ round($w * .7226, 1) }}pt; top: 26pt; font-size: 7.36pt; line-height: 8.4pt;">{{ $date->format('d.m.y') }}</div>
    @if($marks['signature'] ?? null)<img src="{{ $marks['signature'] }}" alt="" style="left: 144.5pt; top: 101.8pt; height: 45.5pt; max-width: 75pt;">@endif
    @if($marks['stamp'] ?? null)<img src="{{ $marks['stamp'] }}" alt="" style="left: 273.5pt; top: 65.5pt; height: 134pt;">@endif
</div>
</div>
</body>
</html>
