<?php

namespace App\Support;

use App\Models\BankTransaction;
use App\Models\Counterparty;
use App\Models\Invoice;
use App\Models\SaleAmountChange;
use App\Models\SalesDocument;

/**
 * Üzləşmə aktı with a buyer (optionally of one project): the invoices billed — as first issued and every change after with
 * its reason — against the money it paid. Each payment settles its own Trade's invoice first, then the oldest open one (same
 * currency); what is left over is an advance. Per currency: the act's balance > 0 — the buyer owes us; < 0 — we owe it.
 */
class ReconciliationAct
{
    /**
     * @return array{invoices: list<array>, payments: list<array>, entries: list<array>, opening: array<string, float>,
     *               totals: array<string, array{invoiced: float, changes: float, paid: float, refunded: float, balance: float, advance: float}>}
     */
    public static function build(Counterparty $cp, ?int $projectId = null, ?string $from = null, ?string $to = null): array
    {
        $to ??= today()->toDateString();
        $inProject = fn ($deal) => $projectId === null || ($deal && (int) $deal->project_id === $projectId);
        $day = fn ($d) => $d instanceof \DateTimeInterface ? $d->format('Y-m-d') : substr((string) $d, 0, 10);

        // the buyer's invoices: commercial invoices (with their revisions) and amounts billed without documents (with their changes)
        $invoices = [];
        foreach (SalesDocument::with(['deal', 'revisions'])->where('kind', 'commercial')->where('counterparty_id', $cp->id)->get() as $ci) {
            if (! $inProject($ci->deal)) {
                continue;
            }
            $revs = $ci->revisions->sortBy('id');
            $invoices[] = ['key' => 'ci'.$ci->id, 'number' => $ci->number, 'kind' => 'Commercial Invoice', 'date' => $day($ci->doc_date), 'cur' => $ci->currency,
                'deal' => $ci->deal, 'project_id' => $ci->deal?->project_id, 'url' => route('sales-documents.show', $ci),
                'initial' => round($revs->isNotEmpty() ? (float) $revs->first()->total_before : $ci->grandTotal(), 2),
                'changes' => $revs->map(fn ($r) => ['date' => $day($r->created_at), 'before' => (float) $r->total_before, 'after' => (float) $r->total_after,
                    'diff' => round((float) $r->difference, 2), 'reason' => $r->reason ?: __('Commercial Invoice dəyişdi')])->values()->all(),
                'final' => round($ci->grandTotal(), 2)];
        }
        $manual = Invoice::with('deal')->where('type', 'supplier')->where('entry_mode', 'manual')->where('status', '!=', 'cancelled')
            ->whereHas('deal', fn ($q) => $q->where('counterparty_id', $cp->id))->get()->filter(fn ($i) => $i->saleTotal() !== null && $inProject($i->deal));
        $changes = SaleAmountChange::whereIn('invoice_id', $manual->pluck('id'))->orderBy('change_date')->orderBy('id')->get()->groupBy('invoice_id');
        foreach ($manual as $inv) {
            $ch = $changes->get($inv->id, collect());
            $invoices[] = ['key' => 'mi'.$inv->id, 'number' => $inv->sale_number ?: $inv->number, 'kind' => __('Faktura'), 'date' => $day($inv->sale_date ?? $inv->invoice_date),
                'cur' => $inv->saleCurrency(), 'deal' => $inv->deal, 'project_id' => $inv->deal?->project_id, 'url' => route('invoices.show', $inv),
                'initial' => round($ch->isNotEmpty() ? (float) $ch->first()->total_before : (float) $inv->saleTotal(), 2),
                'changes' => $ch->map(fn ($c) => ['date' => $day($c->change_date), 'before' => (float) $c->total_before, 'after' => (float) $c->total_after,
                    'diff' => round((float) $c->difference, 2), 'reason' => $c->reason])->values()->all(),
                'final' => (float) $inv->saleTotal()];
        }
        $invoices = collect($invoices)->filter(fn ($i) => $i['date'] <= $to)->sortBy(fn ($i) => $i['date'].$i['key'])->values()->all();

        // the money: what the buyer paid us (and what we paid back to it)
        $payments = BankTransaction::with('deal')->where('counterparty_id', $cp->id)->where('kind', 'regular')->where('transaction_date', '<=', $to.' 23:59:59')
            ->when($projectId, fn ($q) => $q->where(fn ($w) => $w->where('project_id', $projectId)->orWhereHas('deal', fn ($d) => $d->where('project_id', $projectId))))
            ->orderBy('transaction_date')->orderBy('id')->get()
            ->map(fn ($t) => ['id' => $t->id, 'date' => $day($t->transaction_date), 'cur' => $t->currency, 'amount' => round((float) $t->amount, 2), 'in' => $t->direction === 'in',
                'deal' => $t->deal, 'project_id' => $t->project_id ?? $t->deal?->project_id, 'purpose' => (string) $t->purpose, 'reference' => $t->reference,
                'url' => auth()->user()?->can('bank.view') ? route('bank.transactions.show', $t) : null, 'covers' => []])->all();

        // each payment settles its Trade's invoices first, then the oldest open ones of its currency
        foreach ($invoices as &$inv) {
            $inv['paid'] = 0.0;
        }
        unset($inv);
        $advance = [];
        foreach ($payments as &$p) {
            if (! $p['in']) {   // money back to the buyer: out of its advance first
                $advance[$p['cur']] = round(($advance[$p['cur']] ?? 0) - $p['amount'], 2);
                continue;
            }
            $left = $p['amount'];
            $order = collect(array_keys($invoices))->filter(fn ($k) => $invoices[$k]['cur'] === $p['cur'])
                ->sortBy(fn ($k) => [($p['deal'] && $invoices[$k]['deal']?->id === $p['deal']->id) ? 0 : 1, $invoices[$k]['date']]);
            foreach ($order as $k) {
                $open = round($invoices[$k]['final'] - $invoices[$k]['paid'], 2);
                if ($left < 0.005) {
                    break;
                }
                if ($open < 0.005) {
                    continue;
                }
                $take = round(min($open, $left), 2);
                $invoices[$k]['paid'] = round($invoices[$k]['paid'] + $take, 2);
                $p['covers'][] = ['number' => $invoices[$k]['number'], 'amount' => $take];
                $left = round($left - $take, 2);
            }
            if ($left >= 0.005) {
                $advance[$p['cur']] = round(($advance[$p['cur']] ?? 0) + $left, 2);
                $p['covers'][] = ['number' => null, 'amount' => $left];
            }
        }
        unset($p);
        foreach ($invoices as &$inv) {
            $inv['left'] = round($inv['final'] - $inv['paid'], 2);
            $inv['status'] = $inv['paid'] < 0.005 ? 'unpaid' : ($inv['left'] < 0.005 ? 'paid' : 'partial');
        }
        unset($inv);

        // the statement: every invoice as first billed, each change, each payment — by day, a running balance per currency
        $rows = [];
        foreach ($invoices as $i) {
            $rows[] = ['date' => $i['date'], 'doc' => $i['kind'].' № '.$i['number'], 'text' => $i['deal'] ? 'Sifariş '.$i['deal']->code : '', 'cur' => $i['cur'], 'debit' => $i['initial'], 'credit' => 0.0, 'url' => $i['url']];
            foreach ($i['changes'] as $c) {
                $rows[] = ['date' => $c['date'], 'doc' => __('Dəyişmə').' · '.$i['number'], 'text' => $c['reason'], 'cur' => $i['cur'],
                    'debit' => max(0, $c['diff']), 'credit' => max(0, -$c['diff']), 'url' => $i['url']];
            }
        }
        foreach ($payments as $p) {
            $rows[] = ['date' => $p['date'], 'doc' => $p['in'] ? __('Ödəniş (daxilolma)') : __('Geri ödəniş'), 'text' => trim(($p['deal'] ? 'Sifariş '.$p['deal']->code.' · ' : '').$p['purpose'], ' ·'),
                'cur' => $p['cur'], 'debit' => $p['in'] ? 0.0 : $p['amount'], 'credit' => $p['in'] ? $p['amount'] : 0.0, 'url' => $p['url']];
        }
        usort($rows, fn ($a, $b) => [$a['date'], $a['credit'] > 0] <=> [$b['date'], $b['credit'] > 0]);
        $running = $opening = [];
        $entries = [];
        foreach ($rows as $r) {
            $running[$r['cur']] = round(($running[$r['cur']] ?? 0) + $r['debit'] - $r['credit'], 2);
            $r['balance'] = $running[$r['cur']];
            if ($from && $r['date'] < $from) {
                $opening[$r['cur']] = $r['balance'];

                continue;
            }
            $entries[] = $r;
        }

        $totals = [];
        foreach (array_unique(array_merge(array_column($invoices, 'cur'), array_column($payments, 'cur'))) as $cur) {
            $inv = array_filter($invoices, fn ($i) => $i['cur'] === $cur);
            $pay = array_filter($payments, fn ($p) => $p['cur'] === $cur);
            $totals[$cur] = [
                'initial' => round(array_sum(array_column($inv, 'initial')), 2),
                'changes' => round(array_sum(array_column($inv, 'final')) - array_sum(array_column($inv, 'initial')), 2),
                'invoiced' => round(array_sum(array_column($inv, 'final')), 2),
                'paid' => round(array_sum(array_map(fn ($p) => $p['amount'], array_filter($pay, fn ($p) => $p['in']))), 2),
                'refunded' => round(array_sum(array_map(fn ($p) => $p['amount'], array_filter($pay, fn ($p) => ! $p['in']))), 2),
                'advance' => round(max(0, $advance[$cur] ?? 0), 2),
            ];
            $totals[$cur]['balance'] = round($totals[$cur]['invoiced'] - $totals[$cur]['paid'] + $totals[$cur]['refunded'], 2);
        }
        ksort($totals);

        return ['invoices' => $invoices, 'payments' => $payments, 'entries' => $entries, 'opening' => $opening, 'totals' => $totals, 'from' => $from, 'to' => $to];
    }

    /**
     * Every buyer and project with a figure: what was billed, paid and is left, per currency — the list of acts.
     *
     * @return list<array{counterparty: Counterparty, project_id: ?int, totals: array<string, array>}>
     */
    public static function overview(): array
    {
        $buyers = Counterparty::whereIn('id', SalesDocument::where('kind', 'commercial')->pluck('counterparty_id')
            ->merge(\App\Models\Deal::whereHas('invoices', fn ($q) => $q->where('entry_mode', 'manual')->whereNotNull('final_amount'))->pluck('counterparty_id'))
            ->filter()->unique())->orderBy('name')->get();
        $out = [];
        foreach ($buyers as $cp) {
            $act = self::build($cp);
            $projects = collect($act['invoices'])->pluck('project_id')->merge(collect($act['payments'])->pluck('project_id'))->unique()->values();
            foreach ($projects as $pid) {
                $totals = [];
                foreach (collect($act['invoices'])->where('project_id', $pid)->groupBy('cur') as $cur => $g) {
                    $totals[$cur]['invoiced'] = round((float) $g->sum('final'), 2);
                }
                foreach (collect($act['payments'])->where('project_id', $pid)->groupBy('cur') as $cur => $g) {
                    $totals[$cur]['paid'] = round((float) $g->where('in', true)->sum('amount') - (float) $g->where('in', false)->sum('amount'), 2);
                }
                foreach ($totals as $cur => &$t) {
                    $t += ['invoiced' => 0.0, 'paid' => 0.0];
                    $t['balance'] = round($t['invoiced'] - $t['paid'], 2);
                }
                unset($t);
                ksort($totals);
                $out[] = ['counterparty' => $cp, 'project_id' => $pid !== null ? (int) $pid : null, 'totals' => $totals];
            }
        }

        return $out;
    }
}
