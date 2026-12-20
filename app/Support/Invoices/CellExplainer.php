<?php

namespace App\Support\Invoices;

use App\Models\Invoice;
use App\Models\InvoiceItem;

/**
 * How one figure of the calculation table was obtained: the sheet's formula with the line's own
 * numbers put in, step by step, and whether a hand-typed figure replaced it. Letters follow the
 * sheet: E Quantity, G Unit Price, H Total, I Logistics, J Unit+Log, K Commission, L Unit CCL,
 * M Total CCL, N Unit RUR, O Total RUR, P rounded Unit RUR, Q Total RUR.
 */
class CellExplainer
{
    /** @return array{title: string, lines: list<string>, result: string, typed: ?string}|null */
    public static function explain(InvoiceItem $it, string $key): ?array
    {
        $inv = $it->invoice;
        $e = (float) $it->quantity;
        $h = (float) $it->total;
        $n4 = fn ($v) => $v === null ? '—' : rtrim(rtrim(number_format((float) $v, 4, ',', ' '), '0'), ',');
        $n2 = fn ($v) => $v === null ? '—' : num($v);
        $cur = $inv->currency;

        $lines = [];
        $title = '';
        $formula = null;   // what the formula gives, regardless of a typed figure
        switch ($key) {
            case 'total':
                $title = 'H — Total';
                $lines[] = 'H = E × G = '.$n4($e).' × '.$n4($it->unit_price).' = '.$n2($e * (float) $it->unit_price);
                if ($it->base_total !== null) {
                    $lines[] = __('Satıcının ilkin məbləği:').' '.$n2($it->base_total)
                        .($it->discount !== null ? ' − '.__('endirim').' '.$n2($it->discount) : '')
                        .($it->freight !== null ? ' + '.__('navlun').' '.$n2($it->freight) : '');
                }
                $formula = $h;
                break;
            case 'logistics':
                $title = 'I — Logistics';
                if ($inv->logistics_method === 'total' && (float) $inv->total > 0) {
                    $formula = $h * (float) $inv->logistics_total / (float) $inv->total;
                    $lines[] = 'I = H × '.__('logistika cəmi').' / '.__('H cəmi');
                    $lines[] = '= '.$n2($h).' × '.$n2($inv->logistics_total).' / '.$n2($inv->total).' = '.$n4($formula);
                    $lines[] = __('Logistika məbləğə görə bölünür: sətrin payı = sətrin Total-ı / fakturanın Total-ı.');
                } elseif ($inv->logistics_rate !== null && $it->logistics_original !== null) {
                    $formula = (float) $it->logistics_original * (float) $inv->logistics_rate;
                    $lines[] = 'I = '.__('sətrin payı').' × '.__('kurs').' = '.$n4($it->logistics_original).' '.$inv->logistics_currency.' × '.$n4($inv->logistics_rate).' = '.$n4($formula);
                } else {
                    $formula = $it->logistics === null ? null : (float) $it->logistics;
                    $lines[] = 'I = '.__('logistika xərcinin bu sətrə düşən payı').' = '.$n4($formula);
                }
                break;
            case 'unit_price_log':
                $title = 'J — Unit Price + Log';
                $i = $it->logisticsExact();
                $formula = $i === null || $e <= 0 ? null : ($h + $i) / $e;
                $lines[] = 'J = (H + I) / E = ('.$n2($h).' + '.$n4($i).') / '.$n4($e).' = '.$n4($formula);
                break;
            case 'fee':
                $title = 'K — Commission';
                $formula = $inv->commission_rate === null ? null : $h * (float) $inv->commission_rate / 100;
                $lines[] = 'K = H × '.__('faiz').' = '.$n2($h).' × '.$inv->commissionLabel().'% = '.$n4($formula);
                break;
            case 'unit_price_ccl_eur':
                $title = 'L — Unit Price CCL '.$cur;
                $i = $it->logisticsExact();
                $k = $it->commissionExact();
                $m = $it->override('total_ccl_eur') ?? ($i === null || $k === null ? null : $h + $i + $k);
                $formula = $m === null || $e <= 0 ? null : $m / $e;
                $lines[] = 'L = (H + I + K) / E = ('.$n2($h).' + '.$n4($i).' + '.$n4($k).') / '.$n4($e).' = '.$n4($formula);
                break;
            case 'total_ccl_eur':
                $title = 'M — Total Price CCL '.$cur;
                $i = $it->logisticsExact();
                $k = $it->commissionExact();
                $typedL = $it->override('unit_price_ccl_eur') !== null;
                if ($typedL || $inv->roundingOf('unit_price_ccl_eur') !== null) {
                    $l = $it->unitPriceCcl();
                    $formula = $l === null ? null : $l * $e;
                    $lines[] = 'M = L × E = '.$n4($l).' × '.$n4($e).' = '.$n2($formula).($typedL ? ' ('.__('L əl ilə yazılıb').')' : '');
                } else {
                    $formula = $i === null || $k === null ? null : $h + $i + $k;
                    $lines[] = 'M = H + I + K = '.$n2($h).' + '.$n4($i).' + '.$n4($k).' = '.$n2($formula).'  (= L × E)';
                }
                break;
            case 'unit_price_rur':
                $title = 'N — Unit Price RUR';
                $l = $it->unitPriceCcl();
                $rate = $inv->fx_rate === null ? null : (float) $inv->fx_rate;
                $formula = $l === null || $rate === null ? null : $l * $rate;
                $target = RubConverter::target($inv);
                $lines[] = 'N = L × '.__('kurs').' = '.$n4($l).' × '.$n4($rate).' = '.$n4($formula);
                if ($inv->fx_base_azn !== null && $inv->fx_target_azn !== null) {
                    $lines[] = __('Kurs').' '.$cur.'/'.$target.' = '.$n4($inv->fx_base_azn).' AZN / '.$n4($inv->fx_target_azn).' AZN'
                        .($inv->fx_date ? ' · '.azdate($inv->fx_date) : '').($inv->fx_source === 'forecast' ? ' · '.__('proqnoz') : ' · CBAR');
                }
                break;
            case 'total_rur':
                $title = 'O — Total Price RUR';
                $nv = $it->unitPriceRub();
                $formula = $nv === null ? null : $nv * $e;
                $lines[] = 'O = N × E = '.$n4($nv).' × '.$n4($e).' = '.$n2($formula);
                break;
            case 'unit_price_rur_rounded':
                $title = 'P — Unit Price RUR ('.__('yuvarlaq').')';
                $nv = $it->unitPriceRub();
                $d = $inv->roundingOf($key) ?? 2;
                $formula = $nv === null ? null : round($nv, $d);
                $lines[] = 'P = ROUND(N; '.$d.') = ROUND('.$n4($nv).'; '.$d.') = '.$n4($formula);
                break;
            case 'total_rur_rounded':
                $title = 'Q — Total Price RUR';
                $p = $it->unitPriceRubRounded();
                $formula = $p === null ? null : round($p * $e, max(2, $inv->roundingOf($key) ?? 2));
                $lines[] = 'Q = P × E = '.$n4($p).' × '.$n4($e).' = '.$n2($formula);
                break;
            default:
                return null;
        }

        $digits = $key === 'unit_price_rur_rounded' ? null : $inv->roundingOf($key);   // P shows its own ROUND
        if ($digits !== null && $formula !== null) {
            $exact = $formula;
            $formula = round($exact, $digits);
            $lines[] = 'ROUND('.$n4($exact).'; '.$digits.') = '.$n4($formula);
        }
        $typed = in_array($key, InvoiceItem::OVERRIDABLE, true) ? $it->override($key) : null;
        if ($typed !== null) {
            $lines[] = __('Bu xanaya rəqəm əl ilə yazılıb: :v — düsturun nəticəsi əvəzinə o götürülür; sonrakı sütunlar ondan hesablanır.', ['v' => $n4($typed)]);
        }

        return ['title' => $title.' · '.__('sətir').' '.$it->line_no, 'lines' => $lines, 'result' => $n4($typed ?? $formula), 'typed' => $typed === null ? null : $n4($typed)];
    }
}
