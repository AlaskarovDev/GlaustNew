<?php

namespace App\Console\Commands;

use App\Models\BankTransaction;
use App\Models\Company;
use App\Models\Counterparty;
use App\Models\Deal;
use App\Models\LogisticsPayment;
use App\Models\Project;
use App\Models\SupplierPayment;
use App\Models\User;
use App\Services\Cbar\CurrencyRates;
use App\Services\DealRemover;
use App\Services\LogisticsService;
use App\Services\NumberGenerator;
use App\Support\Deals\DealCode;
use App\Support\Invoices\ManualInvoice;
use App\Support\Reports\BalanceReport;
use App\Support\Reports\CashflowReport;
use App\Support\Reports\FounderReport;
use App\Support\Reports\ProfitLossReport;
use App\Support\Tenancy\Tenant;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Brings in the Trades of a company's own report (its Excel register) whose money is already in the books: the bank
 * operations of the statements and their expenses. Each Trade is marked «mənfəət-zərərə artıq daxildir» (pl_external)
 * and only binds those operations — no new bank operation, expense or exchange is made. Before anything is kept, the
 * P&L, cash flow, balance and founders' report of every year asked are built before and after; one qəpik of difference
 * and nothing is written. --dry always rolls back.
 *
 * Payload (JSON file): parties [{key, name, type}], projects [{key, code, name, currency}], deals [{key, project, title,
 * date, seller, buyer, currency, sale_currency, completed, invoices [{number, date, amount, final: {amount, currency, number, date}}],
 * receipts [tx id], payments [{tx, amount, date}], logistics [{party, number, date, amount, currency, act_number, act_date, invoice, payments [{tx, amount}]}]}].
 */
class ReportTradesCommand extends Command
{
    protected $signature = 'glaust:report-trades {company} {file?} {--tag=report} {--years=2025,2026} {--dry} {--undo}';

    protected $description = 'Bring in the Trades of the company\'s own report, bound to bank operations already in the books (the P&L stays as it is)';

    private array $party = [];

    public function handle(): int
    {
        $company = Company::find($this->argument('company'));
        $tag = preg_replace('/[^A-Za-z0-9_-]/', '', (string) $this->option('tag')) ?: 'report';
        if (! $company) {
            $this->error('Şirkət tapılmadı.');

            return self::FAILURE;
        }

        return app(Tenant::class)->runAs($company, function () use ($tag) {
            $user = User::forTenant()->orderBy('id')->first();
            $user && auth()->setUser($user);
            $years = array_values(array_filter(array_map('intval', explode(',', (string) $this->option('years')))));

            if ($this->option('undo')) {
                return $this->undo($tag, $years);
            }
            $data = json_decode((string) @file_get_contents((string) $this->argument('file')), true);
            if (! is_array($data)) {
                $this->error('Məlumat oxunmadı.');

                return self::FAILURE;
            }
            if (Deal::where('notes', "report:{$tag}")->exists()) {
                $this->error("«{$tag}» artıq yazılıb — əvvəlcə --undo.");

                return self::FAILURE;
            }

            $before = $this->snapshot($years);
            DB::beginTransaction();
            try {
                $this->book($data, $tag, $user?->id ?? 0);
            } catch (ValidationException $e) {
                DB::rollBack();
                $this->error('XƏTA: '.collect($e->errors())->flatten()->first());

                return self::FAILURE;
            } catch (\Throwable $e) {
                DB::rollBack();
                $this->error('XƏTA: '.$e->getMessage().' @ '.basename($e->getFile()).':'.$e->getLine());

                return self::FAILURE;
            }
            $same = $this->same($before, $this->snapshot($years));
            if ($this->option('dry') || ! $same) {
                DB::rollBack();
                $this->info($same ? 'Yoxlama bitdi: hesabatlar eynidir — heç nə yazılmadı.' : 'Hesabatlar dəyişərdi — heç nə yazılmadı.');

                return $same ? self::SUCCESS : self::FAILURE;
            }
            DB::commit();
            $this->info('Yazıldı: hesabatlar eynidir.');

            return self::SUCCESS;
        });
    }

    private function book(array $data, string $tag, int $userId): void
    {
        $rates = app(CurrencyRates::class);
        foreach ($data['parties'] ?? [] as $p) {
            $this->party[$p['key']] = Counterparty::whereRaw('lower(name) = ?', [mb_strtolower($p['name'])])->first()
                ?? Counterparty::create(['name' => $p['name'], 'type' => $p['type'], 'entity_type' => 'legal', 'country' => $p['country'] ?? 'Rusiya', 'notes' => "report:{$tag}"]);
        }
        $projects = [];
        foreach ($data['projects'] ?? [] as $p) {
            $projects[$p['key']] = Project::firstOrCreate(['code' => $p['code']], ['name' => $p['name'], 'status' => 'active', 'priority' => 'medium',
                'currency' => $p['currency'], 'start_date' => $p['start'] ?? null, 'description' => "report:{$tag}",
                'supplier_id' => isset($p['seller']) ? $this->party[$p['seller']]->id : null, 'counterparty_id' => isset($p['buyer']) ? $this->party[$p['buyer']]->id : null]);
        }

        $used = [];
        $tx = function (int $id, string $dir) use (&$used): BankTransaction {
            $t = BankTransaction::find($id) ?? throw new \RuntimeException("bank əməliyyatı #{$id} tapılmadı");
            if ($t->direction !== $dir || $t->kind !== 'regular') {
                throw new \RuntimeException("bank əməliyyatı #{$id}: {$t->direction}/{$t->kind}, gözlənilən {$dir}");
            }

            return $t;
        };
        $n = ['deals' => 0, 'invoices' => 0, 'receipts' => 0, 'payments' => 0, 'acts' => 0, 'logistics' => 0];
        foreach ($data['deals'] as $d) {
            $seller = isset($d['seller']) ? $this->party[$d['seller']] : null;
            $name = DealCode::suggest($seller, $this->party[$d['buyer']]);   // FGP/01 … as a new order of these sides is named
            $deal = Deal::create([
                'project_id' => $projects[$d['project']]->id, 'code' => $name['code'] ?? app(NumberGenerator::class)->next('deal'),
                'title' => mb_substr(trim(($name['title'] ?? '').' · '.$d['title'], ' ·'), 0, 190),
                'deal_date' => $d['date'], 'currency' => $d['currency'], 'sale_currency' => $d['sale_currency'], 'status' => 'active',
                'supplier_id' => $seller?->id, 'counterparty_id' => $this->party[$d['buyer']]->id,
                'pl_external' => true, 'notes' => "report:{$tag}",
            ]);
            $n['deals']++;
            $invoices = [];
            foreach ($d['invoices'] as $i) {
                $inv = app(ManualInvoice::class)->create($deal, ['number' => $i['number'], 'invoice_date' => $i['date'], 'currency' => $d['currency'], 'amount' => (float) $i['amount']], $userId);
                $f = $i['final'] ?? null;
                $inv->update(['final_amount' => $f ? round((float) $f['amount'], 2) : null, 'final_currency' => $f['currency'] ?? null,
                    'sale_number' => $f ? mb_substr((string) $f['number'], 0, 190) : null, 'sale_date' => $f['date'] ?? null, 'status' => 'confirmed']);
                $invoices[] = $inv;
                $n['invoices']++;
            }
            foreach ($d['receipts'] as $id) {
                $t = $tx((int) $id, 'in');
                if ($t->deal_id || isset($used['in'][$t->id])) {
                    throw new \RuntimeException("mədaxil #{$t->id} artıq sifarişə bağlıdır");
                }
                $used['in'][$t->id] = true;
                BankTransaction::whereKey($t->id)->update(['deal_id' => $deal->id]);   // only the link: amount, date, project and party stay
                $n['receipts']++;
            }
            foreach ($d['payments'] as $p) {
                $t = $tx((int) $p['tx'], (float) $p['amount'] < 0 ? 'in' : 'out');
                $amount = round((float) $p['amount'], 2);
                $acc = $t->account;
                if ($acc->currency !== $d['currency']) {
                    throw new \RuntimeException("satıcıya ödəniş #{$t->id}: hesab {$acc->currency}, faktura {$d['currency']}");
                }
                $rate = $rates->rate($d['currency'], $t->transaction_date->format('Y-m-d'));
                SupplierPayment::create([
                    'deal_id' => $deal->id, 'counterparty_id' => $deal->supplier_id, 'payment_date' => $t->transaction_date->format('Y-m-d'), 'currency' => $d['currency'], 'amount' => $amount,
                    'bank_account_id' => $acc->id, 'account_currency' => $acc->currency, 'cbar_rate' => $rate, 'cbar_account_rate' => $rate, 'cbar_cross' => 1, 'bank_rate' => 1,
                    'account_amount_cbar' => $amount, 'account_amount' => $amount, 'difference' => 0, 'difference_azn' => 0, 'fee_amount' => 0, 'fee_account_amount' => 0,
                    'transaction_id' => $t->id, 'reference' => Deal::LINKED.$tag, 'purpose' => mb_substr((string) $t->purpose, 0, 250), 'created_by' => $userId ?: null,
                ]);
                $n['payments']++;
            }
            foreach ($d['logistics'] as $l) {
                $act = app(LogisticsService::class)->createAct($deal, [
                    'counterparty_id' => $this->party[$l['party']]->id, 'invoice_id' => isset($l['invoice']) ? ($invoices[$l['invoice']]->id ?? null) : null,
                    'logistics_invoice_number' => $l['number'] ? mb_substr($l['number'], 0, 64) : null, 'logistics_invoice_date' => $l['date'],
                    'act_number' => mb_substr((string) ($l['act_number'] ?: ($l['number'] ?: '—')), 0, 64), 'act_date' => $l['act_date'] ?? null,
                    'currency' => $l['currency'], 'amount' => (float) $l['amount'], 'payment_plan' => 'invoice', 'notes' => "report:{$tag}",
                ]);
                $n['acts']++;
                foreach ($l['payments'] as $p) {
                    $t = $tx((int) $p['tx'], 'out');
                    $acc = $t->account;
                    if ($acc->currency !== $l['currency']) {
                        throw new \RuntimeException("logistika ödənişi #{$t->id}: hesab {$acc->currency}, invoys {$l['currency']}");
                    }
                    $day = $t->transaction_date->format('Y-m-d');
                    $rate = $rates->rate($l['currency'], $day);
                    $share = round((float) $p['amount'], 2);
                    LogisticsPayment::create([
                        'logistics_act_id' => $act->id, 'deal_id' => $deal->id, 'payment_date' => $day, 'act_amount' => $share, 'currency' => $acc->currency,
                        'cbar_act_rate' => $rate, 'cbar_rate' => $rate, 'cbar_cross' => 1, 'bank_rate' => 1, 'amount_cbar' => $share, 'amount' => $share,
                        'difference' => 0, 'difference_azn' => 0, 'fee_amount' => 0, 'fee_azn' => 0, 'fee_eur' => 0, 'fee_account_amount' => 0,
                        'bank_account_id' => $acc->id, 'transaction_id' => $t->id, 'reference' => Deal::LINKED.$tag, 'created_by' => $userId ?: null,
                    ]);
                    $n['logistics']++;
                }
            }
            $deal->update(['status' => ! empty($d['completed']) ? 'completed' : 'invoiced']);
        }
        $this->line("{$n['deals']} sifariş, {$n['invoices']} satıcı fakturası, {$n['receipts']} mədaxil, {$n['payments']} satıcıya ödəniş, {$n['acts']} logistika invoysu, {$n['logistics']} logistika ödənişi bağlandı.");
    }

    /** The books as the reports show them: every year's P&L, cash flow, balance at its end and founders' report; the accounts today. */
    private function snapshot(array $years): array
    {
        $out = [];
        foreach ($years as $y) {
            $end = min("{$y}-12-31", today()->toDateString());
            $out["pl{$y}"] = (new ProfitLossReport)->build("{$y}-01", "{$y}-12");
            $out["cf{$y}"] = (new CashflowReport(null, 'cbar'))->build("{$y}-01", "{$y}-12");
            $out["bal{$y}"] = app(BalanceReport::class)->build($end);
            $out["fo{$y}"] = (new FounderReport)->build("{$y}-01-01", $end);
        }
        $out['accounts'] = \App\Models\BankAccount::orderBy('id')->get()->map(fn ($a) => [$a->id, $a->balance()])->all();

        return json_decode(json_encode($out), true);
    }

    private function same(array $a, array $b): bool
    {
        $diff = [];
        $walk = function ($x, $y, string $path) use (&$walk, &$diff) {
            if (count($diff) >= 15) {
                return;
            }
            if (is_array($x) && is_array($y)) {
                foreach (array_unique(array_merge(array_keys($x), array_keys($y))) as $k) {
                    if ($k === 'u') {   // a link (a bank operation now opens its order): not a figure
                        continue;
                    }
                    $walk($x[$k] ?? null, $y[$k] ?? null, $path.'.'.$k);
                }
            } elseif ($x !== $y) {
                $diff[] = $path.': '.json_encode($x, JSON_UNESCAPED_UNICODE).' → '.json_encode($y, JSON_UNESCAPED_UNICODE);
            }
        };
        foreach ($a as $k => $v) {
            $walk($v, $b[$k] ?? null, $k);
            $this->line(($diff ? '✗ ' : '✓ ').$k);
            if ($diff) {
                break;
            }
        }
        foreach ($diff as $d) {
            $this->warn(mb_substr($d, 0, 300));
        }

        return ! $diff;
    }

    private function undo(string $tag, array $years): int
    {
        $before = $this->snapshot($years);
        DB::beginTransaction();
        $deals = Deal::where('notes', "report:{$tag}")->get();
        $deals->each(fn ($d) => app(DealRemover::class)->deleteDeal($d));
        $projects = Project::where('description', "report:{$tag}")->whereDoesntHave('deals')->get();
        $projects->each->delete();
        $parties = Counterparty::where('notes', "report:{$tag}")->get()->filter(fn ($c) => ! Deal::where('supplier_id', $c->id)->orWhere('counterparty_id', $c->id)->exists());
        $parties->each->delete();
        if (! $this->same($before, $this->snapshot($years)) && ! $this->confirm('Hesabatlar dəyişir. Yenə də geri alınsın?', false)) {
            DB::rollBack();

            return self::FAILURE;
        }
        DB::commit();
        $this->info("Geri alındı: {$deals->count()} sifariş, {$projects->count()} layihə, {$parties->count()} tərəf.");

        return self::SUCCESS;
    }
}
