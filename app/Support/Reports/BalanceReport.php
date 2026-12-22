<?php

namespace App\Support\Reports;

use App\Models\BankAccount;
use App\Models\BankTransaction;
use App\Models\Deal;
use App\Services\Cbar\CurrencyRates;

/**
 * Balans (the company's «BALANS» sheet) at a day, in AZN — from recorded data:
 *   AKTİVLƏR   1 / 2 Əsas vəsaitlər — bought (net of VAT) / their wear (the amortisation booked)
 *              50 Kassa (the cash desk) · 51 Hesablaşma hesabı (AZN accounts) · 52 Valyuta hesabı (currency accounts at CBAR of the day)
 *              61 Verilmiş avanslar — paid to a seller (or logistics) for what has not come yet (no act / invoice by the day)
 *              62 Alıcılarla hesablaşmalar — sold (act done), not yet received
 *   PASSİVLƏR  60 Malsatanlarla hesablaşmalar — bought (act done) or logistics acted, not yet paid; a supplier's service
 *                 booked as «Hesablanıb» (with its counterparty) less what was paid it
 *              64 Alınmış avanslar — received from a buyer before the act
 *              80 Mənfəət və zərər — the year's result to the day (ProfitLossReport)
 *              68, 75, 85 … (and 41 Mallar on the assets) — the 1C figures given (Balans qalığı), the latest on or before the day
 *              (1 / 2 too: a 1C figure stands for what was bought and worn before it)
 *              a 1C correction (Balans qalığı on 60/61/62/64/88) counts on its own day only
 *              88 Bölüşdürülməmiş mənfəət — the results of the years before, after their profit tax, less the dividends paid
 *                 (expense categories named «…dividend…»: the dividend and the tax withheld on it)
 * Every currency amount at CBAR of the day (the sheet's «Açıq hesab 61.2 / 64.2»: amount × the month-end rate).
 * «Fərq» = assets − the rest: the capital and whatever money moved outside the books.
 */
class BalanceReport
{
    public function __construct(private CurrencyRates $rates) {}

    /** @return array{date: string, assets: array, liabilities: array, assetsTotal: float, liabilitiesTotal: float, gap: float} */
    public function build(string $date): array
    {
        $rate = fn (string $cur) => $cur === 'AZN' ? 1.0 : $this->rates->tryRate($cur, $date);
        $line = fn (string $label) => ['label' => $label, 'value' => 0.0, 'items' => []];
        $assets = ['1' => $line(__('Əsas vəsaitlər')), '2' => $line(__('Əsas vəsaitlərin köhnəlməsi')), '50' => $line(__('Kassa')), '51' => $line(__('Hesablaşma hesabı')), '52' => $line(__('Valyuta hesabı')), '61' => $line(__('Verilmiş avanslar üzrə hesablaşmalar')),
            '62' => $line(__('Alıcılar və sifarişçilərlə hesablaşmalar'))];
        $liab = ['60' => $line(__('Malsatan və podratçılarla hesablaşmalar')), '64' => $line(__('Alınmış avanslar üzrə hesablaşmalar')),
            '80' => $line(__('Mənfəət və zərər')), '88' => $line(__('Bölüşdürülməmiş mənfəət (ödənilməmiş zərər)'))];
        // $det: the operations the figure is made of — [date, text, amount in $cur, url?], adding up to $amount
        $put = function (array &$side, string $code, float $amount, string $cur, string $text, ?string $url = null, array $det = []) use ($rate) {
            if (abs($amount) < 0.005) {
                return;
            }
            $r = $rate($cur);
            $azn = $r === null ? 0.0 : round($amount * $r, 2);
            $side[$code]['value'] += $azn;
            $side[$code]['items'][] = ['t' => $text, 'c' => num($amount).' '.$cur.($cur === 'AZN' ? '' : ' × '.($r ? rate_fmt($r) : '?').' CBAR'), 'v' => $azn, 'u' => $url,
                'cur' => $cur, 'a' => round($amount, 2), 'd' => array_values(array_map(fn ($x) => ['d' => $x[0] ? azdate($x[0]) : '', 't' => $x[1], 'a' => round((float) $x[2], 2), 'u' => $x[3] ?? null],
                    array_filter($det, fn ($x) => abs((float) $x[2]) >= 0.005 || $x[0] === null)))];
        };
        // the same operations turned round (an amount owed shown as an advance, or back)
        $flip = fn (array $det) => array_map(fn ($x) => [$x[0], $x[1], -$x[2], $x[3] ?? null], $det);

        // the money on the accounts
        foreach (BankAccount::orderBy('bank_name')->orderBy('name')->get() as $a) {
            $txs = BankTransaction::with('counterparty:id,name')->where('bank_account_id', $a->id)->where('transaction_date', '<=', $date.' 23:59:59')
                ->orderBy('transaction_date')->orderBy('id')->get(['id', 'transaction_date', 'direction', 'amount', 'counterparty_id', 'purpose', 'deal_id']);
            $opening = $a->opening_date === null || $a->opening_date->toDateString() <= $date ? (float) $a->opening_balance : 0.0;
            $bal = $opening + (float) $txs->sum(fn ($t) => $t->direction === 'in' ? (float) $t->amount : -(float) $t->amount);
            $det = abs($opening) >= 0.005 ? [[$a->opening_date ?? '', __('Açılış qalığı'), $opening]] : [];
            foreach ($txs as $t) {
                $det[] = [$t->transaction_date, trim(($t->counterparty?->name ? $t->counterparty->name.' · ' : '').(string) $t->purpose, ' ·'),
                    $t->direction === 'in' ? (float) $t->amount : -(float) $t->amount, $t->deal_id ? route('deals.show', $t->deal_id) : null];
            }
            $cash = mb_stripos($a->bank_name.' '.$a->name, 'kassa') !== false;   // the cash desk is a line of its own (50)
            $put($assets, $cash ? '50' : ($a->currency === 'AZN' ? '51' : '52'), round($bal, 2), $a->currency, $a->bank_name.' · '.$a->name, route('bank.accounts.statement', $a), $det);
        }

        // the Trades: what was paid and received by the day against what has come (the act) by it
        $deals = Deal::inBooks()->with(['supplierPayments', 'payments', 'logisticsActs.payments', 'logisticsActs.counterparty', 'supplier', 'counterparty'])->get();
        $rows = collect(app(TradeReport::class)->rows($deals, $date))->groupBy(fn ($r) => $r['deal']->id);
        foreach ($deals as $deal) {
            $rs = $rows->get($deal->id);
            if (! $rs) {
                continue;
            }
            $first = $rs->first();
            $done = $rs->every(fn ($r) => ! $r['provisional'] && $r['BI'] !== null);   // every invoice has its act by the day
            $cur = $first['cur'];
            $saleCur = $first['saleCur'];
            $tag = 'Sifariş '.$deal->code;
            $url = route('deals.show', $deal);

            // the seller — its invoices (once every act is in) against the payments, each with its day
            $owed = (float) $rs->sum('D');
            $paidList = $deal->supplierPayments->filter(fn ($p) => $p->payment_date->toDateString() <= $date)->sortBy('payment_date');
            $paid = (float) $paidList->sum('amount');
            $seller = $deal->supplier?->name;
            $payDet = $paidList->map(fn ($p) => [$p->payment_date, __('Satıcıya ödəniş').($seller ? ' · '.$seller : '').($p->reference ? ' · '.$p->reference : ''), (float) $p->amount, $url])->values()->all();
            $invDet = $rs->map(fn ($r) => [$r['seller_date'], __('Satıcının fakturası').' № '.$r['seller_no'].($seller ? ' · '.$seller : ''), (float) $r['D'], route('invoices.show', $r['invoice'])])->values()->all();
            if ($done) {
                $left = round($owed - $paid, 2);
                $det = array_merge($invDet, $flip($payDet));   // owed − paid
                $left > 0 ? $put($liab, '60', $left, $cur, $tag.' · '.__('satıcıya borc'), $url, $det) : $put($assets, '61', -$left, $cur, $tag.' · '.__('satıcıya artıq ödəniş'), $url, $flip($det));
            } else {
                $put($assets, '61', $paid, $cur, $tag.' · '.__('satıcıya avans'), $url, array_merge($payDet, [[null, __('Akt hələ yoxdur — ödəniş avans sayılır'), 0]]));
            }

            // the buyer — our invoices (once every act is in) against what came in
            $sold = (float) $rs->sum('H');
            $gotList = $deal->payments->where('currency', $saleCur)->filter(fn ($t) => $t->transaction_date->toDateString() <= $date)->sortBy('transaction_date');
            $got = (float) $gotList->sum('amount');
            $buyer = $deal->counterparty?->name;
            $gotDet = $gotList->map(fn ($t) => [$t->transaction_date, __('Alıcıdan daxilolma').($buyer ? ' · '.$buyer : '').($t->purpose ? ' · '.$t->purpose : ''), (float) $t->amount, $url])->values()->all();
            $saleDet = $rs->filter(fn ($r) => $r['H'] !== null)->map(fn ($r) => [$r['buyer_date'], __('Alıcıya faktura').($r['buyer_no'] ? ' № '.$r['buyer_no'] : '').($buyer ? ' · '.$buyer : ''), (float) $r['H'], route('invoices.show', $r['invoice'])])->values()->all();
            if ($done) {
                $left = round($sold - $got, 2);
                $det = array_merge($saleDet, $flip($gotDet));   // sold − received
                $left > 0 ? $put($assets, '62', $left, $saleCur, $tag.' · '.__('alıcının borcu'), $url, $det) : $put($liab, '64', -$left, $saleCur, $tag.' · '.__('alıcıdan artıq daxilolma'), $url, $flip($det));
            } else {
                $put($liab, '64', $got, $saleCur, $tag.' · '.__('alıcıdan avans'), $url, array_merge($gotDet, [[null, __('Akt hələ yoxdur — daxilolma avans sayılır'), 0]]));
            }

            // logistics: each act against its act's day — paid before the act, the money is an advance to the carrier (61), as 1C has it
            foreach ($deal->logisticsActs as $act) {
                $billed = ($act->act_date?->toDateString() ?? '9999') <= $date ? (float) $act->amount : 0.0;
                $actPays = $act->payments->filter(fn ($p) => $p->payment_date->toDateString() <= $date)->sortBy('payment_date');
                $paidAct = (float) $actPays->sum('act_amount');
                $left = round($billed - $paidAct, 2);
                $carrier = $act->counterparty?->name;
                $inv = $act->logistics_invoice_number ? ' · '.__('invoys').' '.$act->logistics_invoice_number : '';
                $det = array_merge(
                    $billed ? [[$act->act_date, __('Logistika aktı').($act->act_number ? ' № '.$act->act_number : '').$inv.($carrier ? ' · '.$carrier : ''), $billed, $url]]
                        : [[null, __('Akt hələ yoxdur').$inv.' — '.__('ödəniş avans sayılır'), 0]],
                    $actPays->map(fn ($p) => [$p->payment_date, __('Logistikaya ödəniş').($carrier ? ' · '.$carrier : '').' · '.num($p->amount).' '.$p->currency, -(float) $p->act_amount, $url])->values()->all());
                $left > 0 ? $put($liab, '60', $left, $act->currency, $tag.' · '.__('logistikaya borc'), $url, $det) : $put($assets, '61', -$left, $act->currency, $tag.' · '.__('logistikaya avans'), $url, $flip($det));
            }
        }

        // 1 / 2: the fixed assets bought (categories «Əsas vəsait»), net of the 18 % VAT, and their wear — the amortisation booked (227.10)
        $upTo = fn ($q) => $q->where(fn ($w) => $w->where('expense_date', '<=', $date.' 23:59:59'));
        // a 1C figure of 1 / 2 (Balans qalığı) stands for what was booked before it: only what comes after it is added here
        $since = fn (string $code) => fn ($q) => ($d = \App\Models\BalanceEntry::where('line', $code)->where('entry_date', '<=', $date.' 23:59:59')->max('entry_date'))
            ? $q->where('expense_date', '>', substr((string) $d, 0, 10).' 23:59:59') : $q;
        foreach (\App\Models\Expense::with('category')->whereHas('category', fn ($q) => $q->where('pl_line', ProfitLossReport::ASSET))->where('status', '!=', 'accrued')->tap($upTo)->tap($since('1'))->get() as $e) {
            $gross = (float) ($e->amount_azn ?? $e->amount);
            $put($assets, '1', round($gross / 1.18, 2), 'AZN', $e->category->name.' · '.azdate($e->expense_date).' · '.__('ƏDV xaric').' ('.num($gross).' / 1,18)');
        }
        foreach (\App\Models\Expense::with('category')->whereHas('category', fn ($q) => $q->where('pl_line', '227.10')->orWhere('name', 'like', '%mortizasiya%'))->tap($upTo)->tap($since('2'))->get() as $e) {
            $put($assets, '2', -(float) ($e->amount_azn ?? $e->amount), 'AZN', $e->category->name.' · '.azdate($e->expense_date).($e->description ? ' · '.$e->description : ''));
        }

        // 60 / 61 beyond the Trades: a supplier's service booked as «Hesablanıb» against what has been paid it (by counterparty)
        $byParty = \App\Models\Expense::with('counterparty')->whereNotNull('counterparty_id')->whereNull('deal_id')->tap($upTo)->get()->groupBy('counterparty_id');
        foreach ($byParty as $items) {
            if (! $items->contains('status', 'accrued')) {
                continue;   // only what was booked as owed first
            }
            $owed = $items->where('status', 'accrued')->sum(fn ($e) => (float) ($e->amount_azn ?? $e->amount));
            $paid = $items->where('status', 'paid')->filter(fn ($e) => ($e->paid_at ?? $e->expense_date)->toDateString() <= $date)->sum(fn ($e) => (float) ($e->amount_azn ?? $e->amount));
            $left = round($owed - $paid, 2);
            $who = $items->first()->counterparty?->name ?? '—';
            $left > 0 ? $put($liab, '60', $left, 'AZN', $who.' · '.__('hesablanmış xidmət, ödənilməyib'))
                : $put($assets, '61', -$left, 'AZN', $who.' · '.__('xidmətə artıq ödəniş'));
        }

        // the 1C accounts the data cannot make (68 the budget, 75, 85, 41 …): the latest figure given on or before the day;
        // a 1C correction of a line the data makes (60, 61, 88 …): on its own day only
        $given = \App\Models\BalanceEntry::where('entry_date', '<=', $date.' 23:59:59')->orderBy('entry_date')->orderBy('id')->get()->groupBy('line');
        $any = false;
        foreach ($given as $code => $es) {
            $code = (string) $code;
            $fix = isset(\App\Models\BalanceEntry::FIXES[$code]);
            $day = $es->last()->entry_date->toDateString();
            if ($fix && $day !== $date) {
                continue;
            }
            $any = true;
            foreach ($es->filter(fn ($e) => $e->entry_date->toDateString() === $day) as $e) {
                $item = ['t' => ($fix ? __('1C düzəlişi') : __('1C üzrə qalıq')).' · '.azdate($e->entry_date).' · '.$e->description, 'c' => null, 'v' => round((float) $e->amount, 2), 'u' => null];
                $label = __(\App\Models\BalanceEntry::LINES[$code] ?? \App\Models\BalanceEntry::FIXES[$code] ?? $code);
                if (in_array($code, \App\Models\BalanceEntry::ASSETS, true)) {
                    $assets[$code] ??= $line($label);
                    $assets[$code]['value'] += (float) $e->amount;
                    $assets[$code]['items'][] = $item;
                } else {
                    $liab[$code] ??= $line($label);
                    $liab[$code]['value'] += (float) $e->amount;
                    $liab[$code]['items'][] = $item;
                }
            }
        }
        // 75: the founders' money in (owed to them) and back out (Təsisçi qoyuluşu) — after the latest 1C figure of 75, which stands for what came before
        $after = isset($given['75']) ? $given['75']->last()->entry_date->toDateString() : null;
        $founderEntries = \App\Models\FounderEntry::where('entry_date', '<=', $date.' 23:59:59')->when($after, fn ($q) => $q->where('entry_date', '>', $after.' 23:59:59'))
            ->with('account')->orderBy('entry_date')->orderBy('id')->get();
        foreach ($founderEntries->groupBy(fn ($e) => $e->founder.'|'.$e->currency) as $group) {
            $liab['75'] ??= $line(__(\App\Models\BalanceEntry::LINES['75'] ?? 'Təsisçilərlə hesablaşmalar'));
            $any = true;
            $first = $group->first();
            $put($liab, '75', round((float) $group->sum(fn ($e) => $e->signed()), 2), $first->currency, __('Təsisçi').' · '.$first->founder.($after ? ' · '.__('1C qalığından sonra') : ''),
                route('founders.index', ['founder' => $first->founder, 'from' => '2000-01-01']),
                $group->map(fn ($e) => [$e->entry_date, ($e->direction === 'in' ? __('Mədaxil') : __('Məxaric')).' · '.$e->account?->bank_name.' · '.$e->account?->name.($e->description ? ' · '.$e->description : ''),
                    $e->signed(), route('founders.edit', $e)])->values()->all());
        }

        // 76: the loans between the companies (what this one owes, less what it is owed, as 1C keeps them) — after the latest 1C figure of 76
        $after = isset($given['76']) ? $given['76']->last()->entry_date->toDateString() : null;
        $me = (int) tenant()?->id;
        $loans = \App\Models\CompanyLoan::where('loan_date', '<=', $date.' 23:59:59')->when($after, fn ($q) => $q->where('loan_date', '>', $after.' 23:59:59'))
            ->with('from', 'to')->orderBy('loan_date')->orderBy('id')->get();
        foreach (\App\Models\CompanyLoan::positions($loans, $me) as $p) {
            $liab['76'] ??= $line(__(\App\Models\BalanceEntry::LINES['76']));
            $any = true;
            $put($liab, '76', $p['amount'], $p['currency'], ($p['amount'] > 0 ? __('Borc aldığımız şirkət') : __('Borc verdiyimiz şirkət')).' · '.$p['company']?->name.($after ? ' · '.__('1C qalığından sonra') : ''), route('company-loans.index'),
                $p['loans']->map(fn ($l) => [$l->loan_date, $l->from?->name.' → '.$l->to?->name.($l->contract_no ? ' · № '.$l->contract_no : ''), $l->signedFor($me), route('company-loans.index')])->values()->all());
        }

        if ($any) {   // in the sheet's order: 1, 2, 41, 50 … / 60, 64, 68 …, 80, 85, 88
            uksort($assets, fn ($a, $b) => (float) $a <=> (float) $b);
            uksort($liab, fn ($a, $b) => (float) $a <=> (float) $b);
        }

        // the result: this year to the day, and the years before
        $year = (int) substr($date, 0, 4);
        $pl = new ProfitLossReport;
        $now = $pl->build("{$year}-01", substr($date, 0, 7));
        $liab['80']['value'] = round(array_sum($now['result']), 2);
        $liab['80']['items'][] = ['t' => __('Mənfəət və zərər').': 01.01.'.$year.' — '.azdate($date), 'c' => null, 'v' => $liab['80']['value'], 'u' => route('analytics.show', ['profit', 'from' => "{$year}-01", 'to' => substr($date, 0, 7)])];
        $firstYear = (int) substr((string) (Deal::inBooks()->min('deal_date') ?? $date), 0, 4);
        // 88: the years before, after their profit tax, less what has been paid out of them (the dividend and its tax)
        for ($y = min($firstYear, $year); $y < $year; $y++) {
            $past = $pl->build("{$y}-01", "{$y}-12");
            $v = round(array_sum($past['result']), 2);
            $liab['88']['value'] += $v;
            $liab['88']['items'][] = ['t' => __('Mənfəət və zərər').' '.$y, 'c' => null, 'v' => $v, 'u' => route('analytics.show', ['profit', 'from' => "{$y}-01", 'to' => "{$y}-12"])];
            if (abs((float) $past['taxTotal']) >= 0.005) {
                $liab['88']['value'] -= (float) $past['taxTotal'];
                $liab['88']['items'][] = ['t' => __('Mənfəət vergisi').' '.$y.' (20 %)', 'c' => null, 'v' => -round((float) $past['taxTotal'], 2), 'u' => null];
            }
        }
        $paidOut = \App\Models\Expense::with('category')->whereHas('category', fn ($q) => $q->where('name', 'like', '%ividend%'))
            ->where('status', 'paid')->where(fn ($q) => $q->where('paid_at', '<=', $date.' 23:59:59')->orWhere(fn ($w) => $w->whereNull('paid_at')->where('expense_date', '<=', $date.' 23:59:59')))->get();
        foreach ($paidOut as $e) {
            $v = round((float) ($e->amount_azn ?? $e->amount), 2);
            $liab['88']['value'] -= $v;
            $liab['88']['items'][] = ['t' => $e->category->name.' · '.azdate($e->paid_at ?? $e->expense_date), 'c' => $e->description, 'v' => -$v, 'u' => null];
        }

        foreach ([&$assets, &$liab] as &$side) {
            foreach ($side as &$l) {
                $l['value'] = round($l['value'], 2);
            }
        }
        unset($side, $l);
        $at = round(array_sum(array_column($assets, 'value')), 2);
        $lt = round(array_sum(array_column($liab, 'value')), 2);

        return ['date' => $date, 'assets' => $assets, 'liabilities' => $liab, 'assetsTotal' => $at, 'liabilitiesTotal' => $lt, 'gap' => round($at - $lt, 2)];
    }
}
