<?php

namespace App\Support\Reports;

use App\Models\Deal;
use App\Models\Expense;
use App\Services\SupplierPaymentService;

/**
 * Mənfəət və zərər (the company's «MZ» sheet), by month, in AZN — from recorded data:
 *   GƏLİRLƏR
 *     200.1.2 Malların təqdim edilməsindən gəlir — in the country (by «MZ düzəlişi» or an income category put on it)
 *     217.2  AR hüdudlarından kənarda əldə edilmiş gəlirlər — each Trade's sale at CBAR of its act date (H × BK), in the act's month
 *     212    Digər faiz gəlirləri  — money in on the bank with an income category put on 212 (e.g. a deposit's interest)
 *     214    müsbət məzənnə fərqi   — the 1C postings (TradeReport::oneC), positives
 *     219.3  mənfi məzənnə fərqi    — the 1C postings, negatives (shown with a minus, as the sheet does)
 *   XƏRCLƏR
 *     221.1.2 Əmək haqqı · 221.2 Sosial sığorta · 230.2 Sığorta haqları · 232 digər — expenses by category, at their date
 *     221.13 Bank xidməti — «Kurs fərqi» of the cash flow (the bank against CBAR) + bank fee expenses
 *     227.10 Amortizasiya · 233.2 Əmlak vergisi — expenses by category (usually accruals: no money moves)
 *     232.1  AR hüdudlarından kənarda gəlirlərin əldə edilməsi ilə bağlı xərclər — the purchase (D × BJ) and the logistics
 *            (BO) of the same Trades at CBAR of the act date, + expenses put on 232.1
 * «MZ düzəlişi» (PlAdjustment): ± AZN on any line by hand, for what the books (1C) hold and the recorded data cannot give.
 * An expense counts at its date whatever its status: paid, unpaid or an accrual («Hesablama» — the 1C accrual of a salary,
 * a depreciation; no money moves, so the cash flow leaves it out).
 *   Mənfəət (zərər) = gəlirlər − xərclər; MV 20 %.
 * A category goes to a line by its «MZ sətri» (categories.pl_line) or, when unset, by its name; «none» keeps it out
 * (a profit tax paid ahead, a fixed asset bought — not an expense of the period).
 */
class ProfitLossReport
{
    /** code => [label, side]; the order of the sheet. */
    public static function lines(): array
    {
        return [
            '200.1.2' => [__('Malların təqdim edilməsindən gəlir'), 'in'],
            '217.2' => [__('AR hüdudlarından kənarda əldə edilmiş gəlirlər'), 'in'],
            '212' => [__('Digər faiz gəlirləri'), 'in'],
            '214' => [__('Xarici valyutaların manata nisbətən müsbət məzənnə fərqi'), 'in'],
            '219.3' => [__('Xarici valyutaların manata nisbətən məzənnəsinin dəyişməsindən yaranan mənfi fərq'), 'in'],
            '221.1.2' => [__('Əmək haqqı və ona bərabər tutulan ödəmələr'), 'out'],
            '221.2' => [__('Sosial sığorta haqları'), 'out'],
            '221.4' => [__('Malın dəyəri'), 'out'],
            '221.5.1.1' => [__('İcarə haqqı'), 'out'],
            '221.6' => [__('Ezamiyyə xərcləri'), 'out'],
            '221.11' => [__('Rabitə xərcləri'), 'out'],
            '221.13' => [__('Bank xidməti üzrə xərclər'), 'out'],
            '221.15' => [__('Bilavasitə malların təqdim edilməsi, işlərin görülməsi və xidmətlərin göstərilməsi ilə bağlı xərclər'), 'out'],
            '227.10' => [__('Amortizasiya'), 'out'],
            '229.1' => [__('Rezident üzrə nəqliyyat xərcləri'), 'out'],
            '230.2' => [__('Ödənilmiş sığorta haqları'), 'out'],
            '232' => [__('Digər xərclər'), 'out'],
            '232.1' => [__('AR hüdudlarından kənarda gəlirlərin əldə edilməsi ilə bağlı xərclər'), 'out'],
            '233.2' => [__('Əmlak vergisi'), 'out'],
        ];
    }

    /** The expense lines a category can be put on (232.1 too: a cost of the foreign sales outside the Trades, e.g. a carrier's services). */
    public static function expenseLines(): array
    {
        return array_filter(self::lines(), fn ($l) => $l[1] === 'out');
    }

    /** The founders' dividend: this share of the net profit (after the 20 % tax), as the MZ sheet takes it. */
    public const DIVIDEND = 0.05;

    /** The lines an expense of its own can be put on, as the form lists them: 232.1 is its «Digər» sub-line (232.1.003). */
    public static function expenseFormLines(): array
    {
        $out = [];
        foreach (self::expenseLines() as $code => [$label]) {
            $out[$code] = $code === '232.1' ? '232.1.003 · '.__('Digər').' — '.$label : $code.' · '.$label;
        }

        return $out;
    }

    /** An expense's line: its own «MZ sətri», else its category's. */
    public static function lineOfExpense(Expense $e): ?string
    {
        return match (true) {
            $e->pl_line === self::NONE, $e->pl_line === self::ASSET => null,
            $e->pl_line !== null && isset(self::lines()[$e->pl_line]) => $e->pl_line,
            default => self::lineOf($e->category),
        };
    }

    /** «MZ sətri» of a category that stays out of the report. */
    public const NONE = 'none';

    /** «MZ sətri» of a fixed asset bought (a computer): out of MZ, on the balance (01, net of VAT), worn by the amortisation (227.10). */
    public const ASSET = 'asset';

    /** A category's line: its own choice, else by its name; null — not in the report. */
    public static function lineOf(?\App\Models\Category $c): ?string
    {
        if ($c?->pl_line === self::NONE || $c?->pl_line === self::ASSET) {
            return null;
        }
        if ($c?->pl_line && isset(self::lines()[$c->pl_line])) {
            return $c->pl_line;
        }
        $name = mb_strtolower((string) $c?->name);

        return match (true) {
            str_contains($name, 'mənfəət vergisi') => null,   // the profit tax is not an expense of the period
            str_contains($name, 'amortizasiya') => '227.10',
            str_contains($name, 'əmlak vergisi') => '233.2',
            $c?->scope === 'income' => str_contains($name, 'faiz') ? '212' : null,
            $c?->name === SupplierPaymentService::FEE_CATEGORY, str_contains($name, 'bank') && str_contains($name, 'komis') => '221.13',
            str_contains($name, 'əmək haqq'), str_contains($name, 'maaş') => '221.1.2',
            str_contains($name, 'dsmf'), str_contains($name, 'sosial') => '221.2',
            str_contains($name, 'sığorta'), str_contains($name, 'sigorta') => '230.2',
            default => '232',
        };
    }

    /**
     * @return array{months: list<string>, lines: array<string, array{label: string, side: string, values: array<string, float>, total: float, items: array<string, list<array>>}>,
     *               in: array<string, float>, out: array<string, float>, result: array<string, float>, tax: array<string, float>, taxTotal: float}
     */
    /** $projectId / $dealId — only that project's / Trade's figures: its Trades, its expenses and money, its exchange results (no company-wide MZ düzəlişi). */
    public function build(string $from, string $to, ?int $projectId = null, array|int|null $dealId = null): array
    {
        $dealId = array_values(array_filter(array_map('intval', (array) $dealId)));   // one Trade or several; [] — every Trade
        if ($dealId) {   // the Trades decide; a project matters only when they are all of one
            $ps = Deal::whereKey($dealId)->pluck('project_id')->unique();
            $projectId = $ps->count() === 1 ? $ps->first() : null;
        }
        $filtered = $projectId || $dealId;
        $months = [];
        for ($m = \Carbon\Carbon::createFromFormat('!Y-m', $from); $m->format('Y-m') <= $to; $m->addMonthNoOverflow()) {
            $months[] = $m->format('Y-m');
        }
        $lines = [];
        foreach (self::lines() as $code => [$label, $side]) {
            $lines[$code] = ['label' => $label, 'side' => $side, 'values' => array_fill_keys($months, 0.0), 'items' => []];
        }
        $add = function (?string $code, string $day, float $azn, array $why) use (&$lines, $months) {
            $m = substr($day, 0, 7);
            if ($code === null || ! in_array($m, $months, true) || abs($azn) < 0.005) {
                return;
            }
            $lines[$code]['values'][$m] += $azn;
            $lines[$code]['items'][$m][] = $why + ['d' => azdate($day), 's' => $day, 'v' => round($azn, 2)];
        };
        $end = \Carbon\Carbon::createFromFormat('!Y-m', $to)->endOfMonth()->toDateString();
        $deals = Deal::query()->when(! $dealId, fn ($q) => $q->inBooks())->when($projectId, fn ($q) => $q->where('project_id', $projectId))->when($dealId, fn ($q) => $q->whereKey($dealId))->get();
        $dealUrls = array_map(fn ($id) => route('deals.show', $id), $dealId);
        // expenses and money in of the filter: the Trade's, or the project's (booked on it or on one of its Trades)
        $scope = fn ($q) => $q->when($dealId, fn ($w) => $w->whereIn('deal_id', $dealId))
            ->when($projectId && ! $dealId, fn ($w) => $w->where(fn ($o) => $o->where('project_id', $projectId)->orWhereIn('deal_id', $deals->pluck('id'))));

        // the Trades: one pass per year — the act-date amounts and the 1C postings of the year (1 January → its end)
        for ($y = (int) substr($from, 0, 4); $y <= (int) substr($to, 0, 4); $y++) {
            $yearEnd = min("{$y}-12-31", $end);
            foreach (app(TradeReport::class)->rows($deals, null, $yearEnd) as $r) {
                $trade = 'Sifariş '.$r['deal']->code.' · '.$r['seller_no'];
                $act = $r['BI'] instanceof \DateTimeInterface ? $r['BI']->format('Y-m-d') : null;
                if ($act && substr($act, 0, 4) === (string) $y && $act <= $yearEnd) {
                    $add('217.2', $act, (float) $r['BM'], ['t' => $trade, 'c' => num((float) $r['H']).' '.$r['saleCur'].' × '.rate_fmt((float) $r['BK']).' CBAR · '.__('akt').' '.azdate($act)]);
                    $add('232.1', $act, (float) $r['BL'], ['t' => $trade.' · '.__('alış'), 'c' => num((float) $r['D']).' '.$r['cur'].' × '.rate_fmt((float) $r['BJ']).' CBAR']);
                    $add('232.1', $act, (float) $r['BO'], ['t' => $trade.' · '.__('logistika'), 'c' => __('logistika ödənişləri × akt gününün CBAR kursu')]);
                }
                foreach ($r['_c1'] ?? [] as $e) {
                    $add($e['diff'] > 0 ? '214' : '219.3', $e['date'], (float) $e['diff'],
                        ['t' => $trade.' · '.$e['item'], 'c' => num($e['amount']).' '.$e['cur'].' × ('.rate_fmt($e['new']).' − '.rate_fmt($e['old']).') · '.azdate($e['from']).' → '.azdate($e['date'])]);
                }
            }
        }

        // the bank against CBAR — the cash flow's «Kurs fərqi» line
        $cash = (new CashflowReport($projectId, 'cbar', $dealId))->build($from, $to);
        foreach ($cash['payments'] as $g) {
            if ($g['kind'] === 'fx') {
                foreach ($g['details'] as $items) {
                    foreach ($items as $i) {
                        if ($dealUrls && ! in_array($i['u'] ?? null, $dealUrls, true)) {
                            continue;
                        }
                        $add('221.13', $i['s'], (float) $i['v'], ['t' => __('Kurs fərqi').' · '.$i['t'], 'c' => $i['c'], 'u' => $i['u'] ?? null]);
                    }
                }
            }
        }

        // expenses, at their date, on their category's line
        $from1 = $from.'-01';
        // the day is stored with its time (00:00:00): «≤ the last day» needs the end of that day, or its expenses drop out
        // an expense taken into goods' cost (Maliyyət dağıtımı) is part of their cost, not of the MZ
        foreach (Expense::with('category')->whereNull('cost_allocation_id')->whereBetween('expense_date', [$from1, $end.' 23:59:59'])->when($filtered, $scope)->get() as $e) {
            $azn = (float) ($e->amount_azn ?? $e->amount);
            $add(self::lineOfExpense($e), $e->expense_date->format('Y-m-d'), $azn,
                ['t' => ($e->category?->name ?? __('Xərc')).' · '.$e->description, 'c' => num((float) $e->amount).' '.$e->currency, 'u' => route('expenses.edit', $e)]);
        }

        // MZ düzəlişləri: the postings by hand, ± on their line
        // one that knows its bank operations («sources») is shown by them, each with its link (and in its own month, when it has a day), not as a correction
        $adjustments = $filtered ? collect() : \App\Models\PlAdjustment::where(fn ($q) => $q->whereBetween('adjustment_date', [$from1, $end.' 23:59:59'])->orWhereNotNull('sources'))->get();
        $bank = \App\Models\BankTransaction::whereKey($adjustments->flatMap(fn ($a) => array_column($a->sources ?? [], 'tx'))->filter()->unique()->all())->pluck('id', 'id');
        foreach ($adjustments as $a) {
            $code = isset($lines[$a->line]) ? $a->line : null;
            $day = $a->adjustment_date->format('Y-m-d');
            $rest = (float) $a->amount;
            foreach ($a->sources ?? [] as $s) {
                $id = isset($s['tx']) ? $bank->get($s['tx']) : null;
                $add($code, $s['d'] ?? $day, (float) $s['v'], ['t' => $s['t'], 'c' => $s['c'] ?? null, 'u' => $id ? route('bank.transactions.show', $id) : null]);
                $rest -= (float) $s['v'];
            }
            $add($code, $day, round($rest, 2), ['t' => ($a->sources ? __('Bank əməliyyatı tapılmayan hissə') : __('MZ düzəlişi')).' · '.$a->description, 'c' => null]);
        }

        // money in with an income category (e.g. a deposit's interest)
        foreach (\App\Models\BankTransaction::with('category')->where('direction', 'in')->where('kind', 'regular')->whereNotNull('category_id')
            ->whereBetween('transaction_date', [$from1, $end.' 23:59:59'])->when($filtered, $scope)->get() as $t) {
            $code = self::lineOf($t->category);
            if ($code && self::lines()[$code][1] === 'in') {
                $add($code, $t->transaction_date->format('Y-m-d'), (float) $t->cbar_amount_azn, ['t' => $t->category->name.($t->purpose ? ' · '.$t->purpose : ''),
                    'c' => num((float) $t->amount).' '.$t->currency, 'u' => route('bank.transactions.show', $t)]);
            }
        }

        $in = $out = $result = $tax = [];
        foreach ($months as $m) {
            $in[$m] = round(array_sum(array_map(fn ($l) => $l['side'] === 'in' ? $l['values'][$m] : 0, $lines)), 2);
            $out[$m] = round(array_sum(array_map(fn ($l) => $l['side'] === 'out' ? $l['values'][$m] : 0, $lines)), 2);
            $result[$m] = round($in[$m] - $out[$m], 2);
            $tax[$m] = round($result[$m] * 0.2, 2);
        }
        foreach ($lines as &$l) {
            $l['values'] = array_map(fn ($v) => round($v, 2), $l['values']);
            $l['total'] = round(array_sum($l['values']), 2);
        }

        // the period's tax from the period's result (as the MZ sheet does), not the sum of the months' rounded taxes
        $taxTotal = round(round(array_sum($result), 2) * 0.2, 2);
        // as the MZ sheet goes on: the net profit after the tax, the founders' dividend of 5 % of it, what is left
        $net = $dividend = $retained = [];
        foreach ($months as $m) {
            $net[$m] = round($result[$m] - $tax[$m], 2);
            $dividend[$m] = round($net[$m] * self::DIVIDEND, 2);
            $retained[$m] = round($net[$m] - $dividend[$m], 2);
        }
        $netTotal = round(round(array_sum($result), 2) - $taxTotal, 2);

        // 232.1 by what it is made of: the purchase, the logistics, the rest (expenses put on 232.1, MZ düzəlişləri);
        // the sub-lines add up to the line (a rounding qəpik goes to the purchase)
        $kinds = ['232.1.001' => [__('Alış (satıcıdan)'), ' · '.__('alış')], '232.1.002' => [__('Logistika'), ' · '.__('logistika')], '232.1.003' => [__('Digər'), null]];
        $subs = [];
        foreach ($kinds as $code => [$label]) {
            $subs[$code] = ['label' => $label, 'values' => array_fill_keys($months, 0.0), 'items' => [], 'total' => 0.0];
        }
        foreach ($lines['232.1']['items'] as $m => $items) {
            foreach ($items as $i) {
                $code = str_ends_with($i['t'], $kinds['232.1.001'][1]) ? '232.1.001' : (str_ends_with($i['t'], $kinds['232.1.002'][1]) ? '232.1.002' : '232.1.003');
                $subs[$code]['values'][$m] += $i['v'];
                $subs[$code]['items'][$m][] = $i;
            }
        }
        foreach ($months as $m) {
            $rest = round($lines['232.1']['values'][$m] - array_sum(array_map(fn ($s) => $s['values'][$m], $subs)), 2);
            $subs['232.1.001']['values'][$m] += $rest;
        }
        foreach ($subs as &$s) {
            $s['values'] = array_map(fn ($v) => round($v, 2), $s['values']);
            $s['total'] = round(array_sum($s['values']), 2);
        }
        unset($s);
        $dividendTotal = round($netTotal * self::DIVIDEND, 2);

        return ['months' => $months, 'lines' => $lines, 'in' => $in, 'out' => $out, 'result' => $result, 'tax' => $tax, 'taxTotal' => $taxTotal,
            'subs' => ['232.1' => $subs], 'net' => $net, 'netTotal' => $netTotal, 'dividend' => $dividend, 'dividendTotal' => $dividendTotal,
            'retained' => $retained, 'retainedTotal' => round($netTotal - $dividendTotal, 2)];
    }
}
